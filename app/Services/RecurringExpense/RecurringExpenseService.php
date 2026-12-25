<?php

namespace App\Services\RecurringExpense;

use App\Models\ExpenseCategory;
use App\Models\RecurringExpense;
use App\Models\RecurringExpenseOccurrence;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use App\Models\UserStore;
use App\Models\Warehouse;
use App\Services\Lifecycle\LifecycleAuditService;
use App\Services\Rbac\RoleResolutionService;
use App\Services\Reporting\ReportAuthorizationService;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RecurringExpenseService
{
    public function __construct(
        private RecurringExpenseScheduleCalculator $calculator,
        private RecurringExpenseExecutionService $executionService,
        private RoleResolutionService $roleResolutionService,
        private ReportAuthorizationService $reportAuthService,
        private LifecycleAuditService $auditService
    ) {
    }

    public function resolveAuthorizedStore(User $actor, ?int $requestedStoreId = null): Store
    {
        if ($requestedStoreId !== null && $requestedStoreId > 0) {
            return $this->reportAuthService->assertUserBelongsToStore($actor, $requestedStoreId);
        }

        $store = $this->roleResolutionService->resolveActiveStore($actor);
        if (! $store) {
            throw new AuthorizationException('An active store context is required for recurring expenses.');
        }

        return $this->reportAuthService->assertUserBelongsToStore($actor, (int) $store->id);
    }

    /**
     * @return array<int, int>|null Null when SuperAdmin has global view; array of store IDs otherwise.
     */
    public function resolveAccessibleStoreIds(User $actor): ?array
    {
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return null;
        }

        $storeIds = UserStore::where('user_id', $actor->id)->pluck('store_id')->map(fn ($id) => (int) $id)->all();
        $ownedStoreIds = Store::withoutGlobalScope('tenant')
            ->where('tenant_id', $actor->tenant_id)
            ->where('user_id', $actor->id)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $merged = array_values(array_unique(array_merge($storeIds, $ownedStoreIds)));

        if (empty($merged)) {
            $active = $this->roleResolutionService->resolveActiveStore($actor);
            if ($active) {
                $merged[] = (int) $active->id;
            }
        }

        return $merged;
    }

    /**
     * @return array{summary: array<string, int>, paginator: LengthAwarePaginator}
     */
    public function listSchedules(User $actor, array $filters = []): array
    {
        $query = $this->scopedScheduleQuery($actor, isset($filters['store_id']) ? (int) $filters['store_id'] : null)
            ->with([
                'store:id,name',
                'warehouse:id,name,store_id',
                'expenseCategory:id,name',
                'assignedUser:id,first_name,last_name,email',
                'createdByUser:id,first_name,last_name',
            ])
            ->withCount([
                'occurrences as generated_count' => fn (Builder $q) => $q->where('status', RecurringExpenseOccurrence::STATUS_GENERATED),
                'occurrences as failed_count' => fn (Builder $q) => $q->where('status', RecurringExpenseOccurrence::STATUS_FAILED),
            ]);

        $summary = $this->buildSummary($actor, isset($filters['store_id']) ? (int) $filters['store_id'] : null);

        if (! empty($filters['status']) && in_array($filters['status'], RecurringExpense::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['frequency']) && in_array($filters['frequency'], RecurringExpense::FREQUENCIES, true)) {
            $query->where('frequency', $filters['frequency']);
        }
        if (! empty($filters['warehouse_id'])) {
            if ($filters['warehouse_id'] === 'store_level') {
                $query->whereNull('warehouse_id');
            } elseif (is_numeric($filters['warehouse_id']) && (int) $filters['warehouse_id'] > 0) {
                $query->where('warehouse_id', (int) $filters['warehouse_id']);
            }
        }
        if (! empty($filters['search'])) {
            $escaped = $this->escapeLike(trim((string) $filters['search']));
            $query->where(function (Builder $q) use ($escaped) {
                $q->where('title', 'LIKE', "%{$escaped}%")
                    ->orWhere('description', 'LIKE', "%{$escaped}%")
                    ->orWhere('notes', 'LIKE', "%{$escaped}%")
                    ->orWhereHas('expenseCategory', fn (Builder $cq) => $cq->where('name', 'LIKE', "%{$escaped}%"))
                    ->orWhereHas('warehouse', fn (Builder $wq) => $wq->where('name', 'LIKE', "%{$escaped}%"));
            });
        }

        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 15)));
        $paginator = $query->orderByRaw("CASE status WHEN 'active' THEN 0 WHEN 'paused' THEN 1 WHEN 'completed' THEN 2 ELSE 3 END")
            ->orderByDesc('id')
            ->paginate($perPage);

        return [
            'summary' => $summary,
            'paginator' => $paginator,
        ];
    }

    public function listHistory(User $actor, array $filters = []): LengthAwarePaginator
    {
        $query = RecurringExpenseOccurrence::withoutGlobalScope('tenant')
            ->with([
                'recurringExpense:id,title,frequency,store_id,warehouse_id,expense_category_id,timezone,status',
                'recurringExpense.expenseCategory:id,name',
                'recurringExpense.warehouse:id,name',
                'recurringExpense.store:id,name',
                'expense:id,reference_code,title,amount,date,lifecycle_state,warehouse_id',
            ]);

        $this->applyOccurrenceScope($query, $actor, isset($filters['store_id']) ? (int) $filters['store_id'] : null);

        if (! empty($filters['recurring_expense_id'])) {
            $query->where('recurring_expense_id', (int) $filters['recurring_expense_id']);
        }
        if (! empty($filters['status']) && in_array($filters['status'], RecurringExpenseOccurrence::STATUSES, true)) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('occurrence_date', '>=', (string) $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('occurrence_date', '<=', (string) $filters['end_date']);
        }
        if (! empty($filters['search'])) {
            $escaped = $this->escapeLike(trim((string) $filters['search']));
            $query->where(function (Builder $q) use ($escaped) {
                $q->where('title_snapshot', 'LIKE', "%{$escaped}%")
                    ->orWhere('error_message', 'LIKE', "%{$escaped}%")
                    ->orWhereHas('expense', fn (Builder $eq) => $eq->where('reference_code', 'LIKE', "%{$escaped}%"))
                    ->orWhereHas('recurringExpense', fn (Builder $rq) => $rq->where('title', 'LIKE', "%{$escaped}%"));
            });
        }

        $perPage = max(5, min(100, (int) ($filters['per_page'] ?? 15)));

        return $query->orderByDesc('occurrence_date')->orderByDesc('id')->paginate($perPage);
    }

    public function getScheduleDetail(User $actor, int $id): array
    {
        $schedule = $this->findAuthorizedSchedule($actor, $id, false);
        $schedule->load([
            'store:id,name',
            'warehouse:id,name,store_id',
            'expenseCategory:id,name',
            'assignedUser:id,first_name,last_name,email',
            'createdByUser:id,first_name,last_name',
            'updatedByUser:id,first_name,last_name',
        ]);

        $occurrences = RecurringExpenseOccurrence::withoutGlobalScope('tenant')
            ->with(['expense:id,reference_code,title,amount,date,lifecycle_state'])
            ->where('recurring_expense_id', $schedule->id)
            ->orderByDesc('occurrence_date')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $counts = RecurringExpenseOccurrence::withoutGlobalScope('tenant')
            ->where('recurring_expense_id', $schedule->id)
            ->selectRaw("
                COUNT(*) as total_count,
                SUM(CASE WHEN status = 'generated' THEN 1 ELSE 0 END) as generated_count,
                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count,
                SUM(CASE WHEN status = 'pending' OR status = 'processing' THEN 1 ELSE 0 END) as pending_count
            ")
            ->first();

        return [
            'schedule' => $this->serializeSchedule($schedule, [
                'generated' => (int) ($counts->generated_count ?? 0),
                'failed' => (int) ($counts->failed_count ?? 0),
                'pending' => (int) ($counts->pending_count ?? 0),
            ]),
            'occurrences' => $occurrences->map(fn (RecurringExpenseOccurrence $occ) => $this->serializeOccurrence($occ))->values()->all(),
        ];
    }

    public function createSchedule(User $actor, array $input): RecurringExpense
    {
        $requestedStoreId = ! empty($input['store_id']) ? (int) $input['store_id'] : null;
        $store = $this->resolveAuthorizedStore($actor, $requestedStoreId);
        $tenantId = (string) $store->tenant_id;

        $category = $this->validateCategory($tenantId, (int) $input['expense_category_id']);
        $warehouse = ! empty($input['warehouse_id'])
            ? $this->validateWarehouse($tenantId, (int) $store->id, (int) $input['warehouse_id'])
            : null;
        $assignedUser = ! empty($input['assigned_user_id'])
            ? $this->validateAssignedUser($tenantId, (int) $input['assigned_user_id'])
            : null;

        $timezone = $this->calculator->resolveTimezone($tenantId, $input['timezone'] ?? null);
        $scheduleFields = $this->normalizeFrequencyFields($input);

        return DB::transaction(function () use ($actor, $store, $tenantId, $category, $warehouse, $assignedUser, $timezone, $scheduleFields, $input): RecurringExpense {
            $schedule = new RecurringExpense([
                'tenant_id' => $tenantId,
                'store_id' => (int) $store->id,
                'warehouse_id' => $warehouse ? (int) $warehouse->id : null,
                'expense_category_id' => (int) $category->id,
                'assigned_user_id' => $assignedUser ? (int) $assignedUser->id : null,
                'created_by_user_id' => (int) $actor->id,
                'updated_by_user_id' => (int) $actor->id,
                'title' => trim((string) $input['title']),
                'amount' => round((float) $input['amount'], 2),
                'frequency' => $scheduleFields['frequency'],
                'day_of_week' => $scheduleFields['day_of_week'],
                'day_of_month' => $scheduleFields['day_of_month'],
                'month_of_year' => $scheduleFields['month_of_year'],
                'timezone' => $timezone,
                'start_date' => $input['start_date'],
                'end_date' => $input['end_date'] ?? null,
                'status' => RecurringExpense::STATUS_ACTIVE,
                'description' => isset($input['description']) ? trim((string) $input['description']) : null,
                'notes' => isset($input['notes']) ? trim((string) $input['notes']) : null,
            ]);

            $firstDate = $this->calculator->computeFirstOccurrence($schedule, null);
            $schedule->next_occurrence_date = $firstDate;
            if ($firstDate === null) {
                $schedule->status = RecurringExpense::STATUS_COMPLETED;
                $schedule->completed_at = now();
            }
            $schedule->save();

            $this->auditService->record(
                entityType: 'recurring_expense',
                entityId: $schedule->id,
                action: 'recurring_created',
                actor: $actor,
                tenantId: $tenantId,
                storeId: (int) $store->id,
                entityReference: $schedule->title,
                reason: "Created {$schedule->frequency} recurring expense schedule",
                beforeValues: null,
                afterValues: $this->auditSnapshot($schedule),
                record: $schedule
            );

            return $schedule->fresh(['store', 'warehouse', 'expenseCategory', 'assignedUser', 'createdByUser']);
        });
    }

    /**
     * Updating a recurring schedule affects future occurrences only.
     * Existing historical generated Expense rows remain untouched.
     */
    public function updateSchedule(User $actor, int $id, array $input): RecurringExpense
    {
        return DB::transaction(function () use ($actor, $id, $input): RecurringExpense {
            $schedule = $this->findAuthorizedSchedule($actor, $id, true);

            if ($schedule->status === RecurringExpense::STATUS_CANCELLED) {
                throw ValidationException::withMessages([
                    'status' => ['Cancelled recurring expense schedules cannot be edited.'],
                ]);
            }

            $before = $this->auditSnapshot($schedule);
            $store = ! empty($input['store_id'])
                ? $this->resolveAuthorizedStore($actor, (int) $input['store_id'])
                : $this->resolveAuthorizedStore($actor, (int) $schedule->store_id);
            $tenantId = (string) $store->tenant_id;

            $categoryId = array_key_exists('expense_category_id', $input)
                ? (int) $input['expense_category_id']
                : (int) $schedule->expense_category_id;
            $this->validateCategory($tenantId, $categoryId);

            $warehouseId = array_key_exists('warehouse_id', $input)
                ? (! empty($input['warehouse_id']) ? (int) $input['warehouse_id'] : null)
                : $schedule->warehouse_id;
            if ($warehouseId !== null) {
                $this->validateWarehouse($tenantId, (int) $store->id, $warehouseId);
            }

            $assignedUserId = array_key_exists('assigned_user_id', $input)
                ? (! empty($input['assigned_user_id']) ? (int) $input['assigned_user_id'] : null)
                : $schedule->assigned_user_id;
            if ($assignedUserId !== null) {
                $this->validateAssignedUser($tenantId, $assignedUserId);
            }

            $merged = [
                'frequency' => $input['frequency'] ?? $schedule->frequency,
                'day_of_week' => array_key_exists('day_of_week', $input) ? $input['day_of_week'] : $schedule->day_of_week,
                'day_of_month' => array_key_exists('day_of_month', $input) ? $input['day_of_month'] : $schedule->day_of_month,
                'month_of_year' => array_key_exists('month_of_year', $input) ? $input['month_of_year'] : $schedule->month_of_year,
            ];
            $scheduleFields = $this->normalizeFrequencyFields($merged);

            $timezone = array_key_exists('timezone', $input)
                ? $this->calculator->resolveTimezone($tenantId, $input['timezone'])
                : (string) $schedule->timezone;

            $effectiveStartDate = $input['start_date'] ?? $this->calculator->toDateString($schedule->start_date);
            $effectiveEndDate = array_key_exists('end_date', $input)
                ? ($input['end_date'] ?: null)
                : $this->calculator->toDateString($schedule->end_date);

            if ($effectiveEndDate !== null && $effectiveStartDate !== null && $effectiveEndDate < $effectiveStartDate) {
                throw ValidationException::withMessages([
                    'end_date' => ['The end date must be a date after or equal to start date.'],
                ]);
            }

            $schedule->fill([
                'store_id' => (int) $store->id,
                'warehouse_id' => $warehouseId,
                'expense_category_id' => $categoryId,
                'assigned_user_id' => $assignedUserId,
                'updated_by_user_id' => (int) $actor->id,
                'title' => array_key_exists('title', $input) ? trim((string) $input['title']) : $schedule->title,
                'amount' => array_key_exists('amount', $input) ? round((float) $input['amount'], 2) : $schedule->amount,
                'frequency' => $scheduleFields['frequency'],
                'day_of_week' => $scheduleFields['day_of_week'],
                'day_of_month' => $scheduleFields['day_of_month'],
                'month_of_year' => $scheduleFields['month_of_year'],
                'timezone' => $timezone,
                'start_date' => $effectiveStartDate,
                'end_date' => $effectiveEndDate,
                'description' => array_key_exists('description', $input)
                    ? ($input['description'] !== null ? trim((string) $input['description']) : null)
                    : $schedule->description,
                'notes' => array_key_exists('notes', $input)
                    ? ($input['notes'] !== null ? trim((string) $input['notes']) : null)
                    : $schedule->notes,
            ]);

            // Future-only boundary: never regenerate dates at or before last_generated_date
            $notBefore = $schedule->last_generated_date
                ? Carbon::createFromFormat('Y-m-d', $this->calculator->toDateString($schedule->last_generated_date), 'UTC')
                    ->addDay()
                    ->toDateString()
                : null;

            $nextDate = $this->calculator->computeFirstOccurrence($schedule, $notBefore);
            $schedule->next_occurrence_date = $nextDate;

            if ($nextDate === null && $schedule->status === RecurringExpense::STATUS_ACTIVE) {
                $schedule->status = RecurringExpense::STATUS_COMPLETED;
                $schedule->completed_at = now();
            } elseif ($nextDate !== null && $schedule->status === RecurringExpense::STATUS_COMPLETED) {
                $schedule->status = RecurringExpense::STATUS_ACTIVE;
                $schedule->completed_at = null;
            }

            $schedule->save();

            $this->auditService->record(
                entityType: 'recurring_expense',
                entityId: $schedule->id,
                action: 'recurring_updated',
                actor: $actor,
                tenantId: $tenantId,
                storeId: (int) $store->id,
                entityReference: $schedule->title,
                reason: 'Updated recurring expense schedule (future occurrences only)',
                beforeValues: $before,
                afterValues: $this->auditSnapshot($schedule),
                record: $schedule
            );

            return $schedule->fresh(['store', 'warehouse', 'expenseCategory', 'assignedUser', 'createdByUser']);
        });
    }

    public function pauseSchedule(User $actor, int $id): RecurringExpense
    {
        return DB::transaction(function () use ($actor, $id): RecurringExpense {
            $schedule = $this->findAuthorizedSchedule($actor, $id, true);

            if ($schedule->status !== RecurringExpense::STATUS_ACTIVE) {
                throw ValidationException::withMessages([
                    'status' => ["Only active schedules can be paused (current status: {$schedule->status})."],
                ]);
            }

            $before = $this->auditSnapshot($schedule);
            $schedule->forceFill([
                'status' => RecurringExpense::STATUS_PAUSED,
                'paused_at' => now(),
                'updated_by_user_id' => (int) $actor->id,
            ])->save();

            $this->auditService->record(
                entityType: 'recurring_expense',
                entityId: $schedule->id,
                action: 'recurring_paused',
                actor: $actor,
                tenantId: (string) $schedule->tenant_id,
                storeId: $schedule->store_id ? (int) $schedule->store_id : null,
                entityReference: $schedule->title,
                reason: 'Recurring expense schedule paused',
                beforeValues: $before,
                afterValues: $this->auditSnapshot($schedule),
                record: $schedule
            );

            return $schedule->fresh(['store', 'warehouse', 'expenseCategory', 'assignedUser', 'createdByUser']);
        });
    }

    public function resumeSchedule(User $actor, int $id): RecurringExpense
    {
        return DB::transaction(function () use ($actor, $id): RecurringExpense {
            $schedule = $this->findAuthorizedSchedule($actor, $id, true);

            if ($schedule->status !== RecurringExpense::STATUS_PAUSED) {
                throw ValidationException::withMessages([
                    'status' => ["Only paused schedules can be resumed (current status: {$schedule->status})."],
                ]);
            }

            $before = $this->auditSnapshot($schedule);
            $localToday = $this->calculator->computeLocalToday((string) $schedule->timezone);
            $lastPlusOne = $schedule->last_generated_date
                ? Carbon::createFromFormat('Y-m-d', $this->calculator->toDateString($schedule->last_generated_date), 'UTC')
                    ->addDay()
                    ->toDateString()
                : $this->calculator->toDateString($schedule->start_date);
            $notBefore = max($localToday, (string) $lastPlusOne);

            $nextDate = $this->calculator->computeFirstOccurrence($schedule, $notBefore);
            $updates = [
                'paused_at' => null,
                'updated_by_user_id' => (int) $actor->id,
                'next_occurrence_date' => $nextDate,
            ];

            if ($nextDate === null) {
                $updates['status'] = RecurringExpense::STATUS_COMPLETED;
                $updates['completed_at'] = now();
            } else {
                $updates['status'] = RecurringExpense::STATUS_ACTIVE;
            }

            $schedule->forceFill($updates)->save();

            $this->auditService->record(
                entityType: 'recurring_expense',
                entityId: $schedule->id,
                action: 'recurring_resumed',
                actor: $actor,
                tenantId: (string) $schedule->tenant_id,
                storeId: $schedule->store_id ? (int) $schedule->store_id : null,
                entityReference: $schedule->title,
                reason: 'Recurring expense schedule resumed',
                beforeValues: $before,
                afterValues: $this->auditSnapshot($schedule),
                record: $schedule
            );

            return $schedule->fresh(['store', 'warehouse', 'expenseCategory', 'assignedUser', 'createdByUser']);
        });
    }

    public function cancelSchedule(User $actor, int $id): RecurringExpense
    {
        return DB::transaction(function () use ($actor, $id): RecurringExpense {
            $schedule = $this->findAuthorizedSchedule($actor, $id, true);

            if ($schedule->status === RecurringExpense::STATUS_CANCELLED) {
                return $schedule->fresh(['store', 'warehouse', 'expenseCategory', 'assignedUser', 'createdByUser']);
            }

            $before = $this->auditSnapshot($schedule);
            $schedule->forceFill([
                'status' => RecurringExpense::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'next_occurrence_date' => null,
                'updated_by_user_id' => (int) $actor->id,
            ])->save();

            // Skip any unexecuted pending occurrences without touching already generated expenses
            RecurringExpenseOccurrence::withoutGlobalScope('tenant')
                ->where('recurring_expense_id', $schedule->id)
                ->where('status', RecurringExpenseOccurrence::STATUS_PENDING)
                ->update([
                    'status' => RecurringExpenseOccurrence::STATUS_SKIPPED,
                    'error_message' => 'Cancelled when parent recurring schedule was cancelled.',
                ]);

            $this->auditService->record(
                entityType: 'recurring_expense',
                entityId: $schedule->id,
                action: 'recurring_cancelled',
                actor: $actor,
                tenantId: (string) $schedule->tenant_id,
                storeId: $schedule->store_id ? (int) $schedule->store_id : null,
                entityReference: $schedule->title,
                reason: 'Recurring expense schedule cancelled (generated history preserved)',
                beforeValues: $before,
                afterValues: $this->auditSnapshot($schedule),
                record: $schedule
            );

            return $schedule->fresh(['store', 'warehouse', 'expenseCategory', 'assignedUser', 'createdByUser']);
        });
    }

    public function retryOccurrence(User $actor, int $occurrenceId): array
    {
        $occurrence = RecurringExpenseOccurrence::withoutGlobalScope('tenant')->findOrFail($occurrenceId);
        $this->findAuthorizedSchedule($actor, (int) $occurrence->recurring_expense_id, false);

        if ($occurrence->status !== RecurringExpenseOccurrence::STATUS_FAILED) {
            throw ValidationException::withMessages([
                'occurrence' => ["Only failed occurrences can be retried (current status: {$occurrence->status})."],
            ]);
        }

        return $this->executionService->executeOccurrence((int) $occurrence->id, false, $actor);
    }

    public function findAuthorizedSchedule(User $actor, int $id, bool $lockForUpdate = false): RecurringExpense
    {
        $query = RecurringExpense::withoutGlobalScope('tenant')->whereKey($id);
        if ($lockForUpdate) {
            $query->lockForUpdate();
        }
        $schedule = $query->firstOrFail();

        if (! $actor->hasRole(Role::SUPER_ADMIN)) {
            if ((string) $schedule->tenant_id !== (string) $actor->tenant_id) {
                throw new AuthorizationException('Cross-tenant recurring expense access denied.');
            }
            if ($schedule->store_id !== null) {
                $this->reportAuthService->assertUserBelongsToStore($actor, (int) $schedule->store_id);
            }
        }

        return $schedule;
    }

    public function serializeSchedule(RecurringExpense $schedule, ?array $countsOverride = null): array
    {
        return [
            'id' => (int) $schedule->id,
            'tenant_id' => (string) $schedule->tenant_id,
            'store_id' => $schedule->store_id ? (int) $schedule->store_id : null,
            'store_name' => $schedule->store?->name,
            'warehouse_id' => $schedule->warehouse_id ? (int) $schedule->warehouse_id : null,
            'warehouse_name' => $schedule->warehouse?->name,
            'expense_category_id' => (int) $schedule->expense_category_id,
            'expense_category_name' => $schedule->expenseCategory?->name,
            'assigned_user_id' => $schedule->assigned_user_id ? (int) $schedule->assigned_user_id : null,
            'assigned_user_name' => $schedule->assignedUser
                ? trim(($schedule->assignedUser->first_name ?? '') . ' ' . ($schedule->assignedUser->last_name ?? ''))
                : null,
            'created_by_user_id' => $schedule->created_by_user_id ? (int) $schedule->created_by_user_id : null,
            'created_by_name' => $schedule->createdByUser
                ? trim(($schedule->createdByUser->first_name ?? '') . ' ' . ($schedule->createdByUser->last_name ?? ''))
                : null,
            'title' => (string) $schedule->title,
            'amount' => (float) $schedule->amount,
            'frequency' => (string) $schedule->frequency,
            'day_of_week' => $schedule->day_of_week !== null ? (int) $schedule->day_of_week : null,
            'day_of_month' => $schedule->day_of_month !== null ? (int) $schedule->day_of_month : null,
            'month_of_year' => $schedule->month_of_year !== null ? (int) $schedule->month_of_year : null,
            'timezone' => (string) $schedule->timezone,
            'start_date' => $this->calculator->toDateString($schedule->start_date),
            'end_date' => $this->calculator->toDateString($schedule->end_date),
            'next_occurrence_date' => $this->calculator->toDateString($schedule->next_occurrence_date),
            'last_generated_date' => $this->calculator->toDateString($schedule->last_generated_date),
            'status' => (string) $schedule->status,
            'description' => $schedule->description,
            'notes' => $schedule->notes,
            'generated_count' => $countsOverride['generated'] ?? (int) ($schedule->generated_count ?? 0),
            'failed_count' => $countsOverride['failed'] ?? (int) ($schedule->failed_count ?? 0),
            'pending_count' => $countsOverride['pending'] ?? 0,
            'last_error_at' => $schedule->last_error_at?->toIso8601String(),
            'last_error_message' => $schedule->last_error_message,
            'paused_at' => $schedule->paused_at?->toIso8601String(),
            'cancelled_at' => $schedule->cancelled_at?->toIso8601String(),
            'completed_at' => $schedule->completed_at?->toIso8601String(),
            'created_at' => $schedule->created_at?->toIso8601String(),
            'updated_at' => $schedule->updated_at?->toIso8601String(),
        ];
    }

    public function serializeOccurrence(RecurringExpenseOccurrence $occ): array
    {
        return [
            'id' => (int) $occ->id,
            'recurring_expense_id' => (int) $occ->recurring_expense_id,
            'schedule_title' => $occ->recurringExpense?->title ?? $occ->title_snapshot,
            'frequency' => $occ->recurringExpense?->frequency,
            'schedule_status' => $occ->recurringExpense?->status,
            'store_id' => $occ->store_id ? (int) $occ->store_id : null,
            'store_name' => $occ->recurringExpense?->store?->name,
            'warehouse_name' => $occ->recurringExpense?->warehouse?->name,
            'expense_category_name' => $occ->recurringExpense?->expenseCategory?->name,
            'expense_id' => $occ->expense_id ? (int) $occ->expense_id : null,
            'expense_reference_code' => $occ->expense?->reference_code,
            'expense_lifecycle_state' => $occ->expense?->lifecycle_state ?? null,
            'occurrence_date' => $this->calculator->toDateString($occ->occurrence_date),
            'status' => (string) $occ->status,
            'attempt_count' => (int) $occ->attempt_count,
            'amount_snapshot' => (float) $occ->amount_snapshot,
            'title_snapshot' => (string) $occ->title_snapshot,
            'correlation_id' => $occ->correlation_id,
            'scheduled_for_at' => $occ->scheduled_for_at?->toIso8601String(),
            'last_attempted_at' => $occ->last_attempted_at?->toIso8601String(),
            'executed_at' => $occ->executed_at?->toIso8601String(),
            'error_message' => $occ->error_message,
        ];
    }

    private function buildSummary(User $actor, ?int $storeId = null): array
    {
        $schedCounts = $this->scopedScheduleQuery($actor, $storeId)
            ->selectRaw("
                COUNT(*) as total_schedules,
                SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active_count,
                SUM(CASE WHEN status = 'paused' THEN 1 ELSE 0 END) as paused_count,
                SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled_count,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count
            ")
            ->first();

        $occQuery = RecurringExpenseOccurrence::withoutGlobalScope('tenant');
        $this->applyOccurrenceScope($occQuery, $actor, $storeId);
        $occCounts = $occQuery->selectRaw("
            SUM(CASE WHEN status = 'generated' THEN 1 ELSE 0 END) as total_generated,
            SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_occurrences
        ")->first();

        return [
            'total_schedules' => (int) ($schedCounts->total_schedules ?? 0),
            'active' => (int) ($schedCounts->active_count ?? 0),
            'paused' => (int) ($schedCounts->paused_count ?? 0),
            'cancelled' => (int) ($schedCounts->cancelled_count ?? 0),
            'completed' => (int) ($schedCounts->completed_count ?? 0),
            'total_generated' => (int) ($occCounts->total_generated ?? 0),
            'failed_occurrences' => (int) ($occCounts->failed_occurrences ?? 0),
        ];
    }

    private function scopedScheduleQuery(User $actor, ?int $requestedStoreId = null): Builder
    {
        $query = RecurringExpense::withoutGlobalScope('tenant');

        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            if ($requestedStoreId !== null && $requestedStoreId > 0) {
                $query->where('store_id', $requestedStoreId);
            }

            return $query;
        }

        $query->where('tenant_id', (string) $actor->tenant_id);

        if ($requestedStoreId !== null && $requestedStoreId > 0) {
            $this->reportAuthService->assertUserBelongsToStore($actor, $requestedStoreId);
            $query->where('store_id', $requestedStoreId);

            return $query;
        }

        $storeIds = $this->resolveAccessibleStoreIds($actor);
        if (empty($storeIds)) {
            $query->whereRaw('1 = 0');

            return $query;
        }

        $query->where(function (Builder $q) use ($storeIds) {
            $q->whereIn('store_id', $storeIds)->orWhereNull('store_id');
        });

        return $query;
    }

    private function applyOccurrenceScope(Builder $query, User $actor, ?int $requestedStoreId = null): void
    {
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            if ($requestedStoreId !== null && $requestedStoreId > 0) {
                $query->where('store_id', $requestedStoreId);
            }

            return;
        }

        $query->where('tenant_id', (string) $actor->tenant_id);

        if ($requestedStoreId !== null && $requestedStoreId > 0) {
            $this->reportAuthService->assertUserBelongsToStore($actor, $requestedStoreId);
            $query->where('store_id', $requestedStoreId);

            return;
        }

        $storeIds = $this->resolveAccessibleStoreIds($actor);
        if (empty($storeIds)) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function (Builder $q) use ($storeIds) {
            $q->whereIn('store_id', $storeIds)->orWhereNull('store_id');
        });
    }

    /**
     * Return authorized dropdown options (stores, warehouses, expense categories, default timezone)
     * so expense managers do not require user/warehouse admin permissions to configure schedules.
     */
    public function getFormOptions(User $actor): array
    {
        $isSuperAdmin = $actor->hasRole(Role::SUPER_ADMIN);
        $tenantId = (string) ($actor->tenant_id ?? '');

        $storeQuery = Store::withoutGlobalScope('tenant')->orderBy('name');
        if (! $isSuperAdmin) {
            $storeIds = $this->resolveAccessibleStoreIds($actor);
            if (empty($storeIds)) {
                $storeQuery->whereRaw('1 = 0');
            } else {
                $storeQuery->where('tenant_id', $tenantId)->whereIn('id', $storeIds);
            }
        }
        $stores = $storeQuery->get(['id', 'name', 'tenant_id']);
        $accessibleStoreIds = $stores->pluck('id')->map(fn ($id) => (int) $id)->all();

        $warehouseQuery = Warehouse::withoutGlobalScope('tenant')->orderBy('name');
        if (! $isSuperAdmin) {
            $warehouseQuery->where('tenant_id', $tenantId);
            if (Schema::hasColumn('warehouses', 'store_id')) {
                if (empty($accessibleStoreIds)) {
                    $warehouseQuery->whereRaw('1 = 0');
                } else {
                    $warehouseQuery->where(function (Builder $q) use ($accessibleStoreIds) {
                        $q->whereIn('store_id', $accessibleStoreIds)->orWhereNull('store_id');
                    });
                }
            }
        }
        if (Schema::hasColumn('warehouses', 'status')) {
            $warehouseQuery->where('status', true);
        }
        $warehouses = $warehouseQuery->get(
            Schema::hasColumn('warehouses', 'store_id')
                ? ['id', 'name', 'store_id']
                : ['id', 'name']
        );

        $categoryQuery = ExpenseCategory::withoutGlobalScope('tenant')->orderBy('name');
        if (! $isSuperAdmin && $tenantId !== '') {
            $categoryQuery->where('tenant_id', $tenantId);
        }
        if (Schema::hasColumn('expense_categories', 'is_active')) {
            $categoryQuery->where('is_active', true);
        }
        $categories = $categoryQuery->get(['id', 'name']);

        return [
            'stores' => $stores->map(fn (Store $s) => [
                'id' => (int) $s->id,
                'name' => (string) $s->name,
            ])->values()->all(),
            'warehouses' => $warehouses->map(fn (Warehouse $w) => [
                'id' => (int) $w->id,
                'name' => (string) $w->name,
                'store_id' => isset($w->store_id) && $w->store_id ? (int) $w->store_id : null,
            ])->values()->all(),
            'expense_categories' => $categories->map(fn (ExpenseCategory $c) => [
                'id' => (int) $c->id,
                'name' => (string) $c->name,
            ])->values()->all(),
            'default_timezone' => $this->calculator->resolveTimezone($tenantId !== '' ? $tenantId : null),
        ];
    }

    private function validateCategory(string $tenantId, int $categoryId): ExpenseCategory
    {
        $category = ExpenseCategory::withoutGlobalScope('tenant')
            ->where('id', $categoryId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $category) {
            throw ValidationException::withMessages([
                'expense_category_id' => ['Selected expense category does not belong to this tenant.'],
            ]);
        }

        if (Schema::hasColumn('expense_categories', 'is_active') && $category->is_active === false) {
            throw ValidationException::withMessages([
                'expense_category_id' => ['Selected expense category is archived and cannot be used for recurring schedules.'],
            ]);
        }

        return $category;
    }

    private function validateWarehouse(string $tenantId, int $storeId, int $warehouseId): Warehouse
    {
        $warehouse = Warehouse::withoutGlobalScope('tenant')
            ->where('id', $warehouseId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $warehouse) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Selected warehouse does not belong to this tenant.'],
            ]);
        }

        if (Schema::hasColumn('warehouses', 'store_id') && $warehouse->store_id && (int) $warehouse->store_id !== $storeId) {
            throw ValidationException::withMessages([
                'warehouse_id' => ['Selected warehouse does not belong to the chosen store.'],
            ]);
        }

        return $warehouse;
    }

    private function validateAssignedUser(string $tenantId, int $userId): User
    {
        $user = User::withoutGlobalScope('tenant')
            ->where('id', $userId)
            ->where('tenant_id', $tenantId)
            ->first();

        if (! $user) {
            throw ValidationException::withMessages([
                'assigned_user_id' => ['Selected user does not belong to this tenant.'],
            ]);
        }

        return $user;
    }

    /**
     * @return array{frequency: string, day_of_week: int|null, day_of_month: int|null, month_of_year: int|null}
     */
    private function normalizeFrequencyFields(array $input): array
    {
        $frequency = (string) ($input['frequency'] ?? '');
        $startDate = ! empty($input['start_date']) ? Carbon::parse((string) $input['start_date'], 'UTC') : null;

        return match ($frequency) {
            RecurringExpense::FREQUENCY_DAILY => [
                'frequency' => $frequency,
                'day_of_week' => null,
                'day_of_month' => null,
                'month_of_year' => null,
            ],
            RecurringExpense::FREQUENCY_WEEKLY => [
                'frequency' => $frequency,
                'day_of_week' => isset($input['day_of_week']) ? (int) $input['day_of_week'] : ($startDate ? (int) $startDate->dayOfWeek : 0),
                'day_of_month' => null,
                'month_of_year' => null,
            ],
            RecurringExpense::FREQUENCY_MONTHLY => [
                'frequency' => $frequency,
                'day_of_week' => null,
                'day_of_month' => isset($input['day_of_month']) ? (int) $input['day_of_month'] : ($startDate ? (int) $startDate->day : 1),
                'month_of_year' => null,
            ],
            RecurringExpense::FREQUENCY_YEARLY => [
                'frequency' => $frequency,
                'day_of_week' => null,
                'day_of_month' => isset($input['day_of_month']) ? (int) $input['day_of_month'] : ($startDate ? (int) $startDate->day : 1),
                'month_of_year' => isset($input['month_of_year']) ? (int) $input['month_of_year'] : ($startDate ? (int) $startDate->month : 1),
            ],
            default => throw ValidationException::withMessages(['frequency' => ['Invalid recurring frequency.']]),
        };
    }

    private function auditSnapshot(RecurringExpense $schedule): array
    {
        return [
            'title' => $schedule->title,
            'amount' => (float) $schedule->amount,
            'frequency' => $schedule->frequency,
            'day_of_week' => $schedule->day_of_week,
            'day_of_month' => $schedule->day_of_month,
            'month_of_year' => $schedule->month_of_year,
            'timezone' => $schedule->timezone,
            'start_date' => $this->calculator->toDateString($schedule->start_date),
            'end_date' => $this->calculator->toDateString($schedule->end_date),
            'next_occurrence_date' => $this->calculator->toDateString($schedule->next_occurrence_date),
            'status' => $schedule->status,
            'store_id' => $schedule->store_id,
            'warehouse_id' => $schedule->warehouse_id,
            'expense_category_id' => $schedule->expense_category_id,
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
