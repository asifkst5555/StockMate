<?php

namespace App\Services\RecurringExpense;

use App\Jobs\ProcessRecurringExpenseOccurrenceJob;
use App\Models\RecurringExpense;
use App\Models\RecurringExpenseOccurrence;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecurringExpenseSchedulerService
{
    public function __construct(private RecurringExpenseScheduleCalculator $calculator)
    {
    }

    /**
     * Find due active schedules across all tenants, reserve idempotent occurrence rows,
     * catch up eligible missed occurrences in controlled batches, and queue execution jobs.
     *
     * @return array{schedules_checked: int, occurrences_dispatched: int, schedules_completed: int}
     */
    public function dispatchDueOccurrences(
        ?Carbon $now = null,
        int $maxSchedules = 100,
        int $maxOccurrencesPerSchedule = 31
    ): array {
        $now = ($now ? $now->copy() : Carbon::now('UTC'))->setTimezone('UTC');
        // Include +1 day UTC ceiling so far-east timezones (up to UTC+14) are never missed by prefiltering.
        $utcUpperBoundDate = $now->copy()->addDay()->toDateString();

        $candidateIds = RecurringExpense::withoutGlobalScope('tenant')
            ->where('status', RecurringExpense::STATUS_ACTIVE)
            ->whereNotNull('next_occurrence_date')
            ->where('next_occurrence_date', '<=', $utcUpperBoundDate)
            ->orderBy('next_occurrence_date')
            ->orderBy('id')
            ->limit(max(1, $maxSchedules))
            ->pluck('id');

        $schedulesChecked = 0;
        $occurrencesDispatched = 0;
        $schedulesCompleted = 0;

        foreach ($candidateIds as $scheduleId) {
            $lock = Cache::lock("recurring_expense_dispatch:{$scheduleId}", 30);
            if (! $lock->get()) {
                continue;
            }

            try {
                $outcome = $this->processSingleSchedule(
                    (int) $scheduleId,
                    $now,
                    max(1, $maxOccurrencesPerSchedule)
                );
                $schedulesChecked++;
                $occurrencesDispatched += $outcome['dispatched'];
                if ($outcome['completed']) {
                    $schedulesCompleted++;
                }
            } finally {
                optional($lock)->release();
            }
        }

        return [
            'schedules_checked' => $schedulesChecked,
            'occurrences_dispatched' => $occurrencesDispatched,
            'schedules_completed' => $schedulesCompleted,
        ];
    }

    /**
     * @return array{dispatched: int, completed: bool}
     */
    private function processSingleSchedule(int $scheduleId, Carbon $now, int $maxOccurrencesPerSchedule): array
    {
        return DB::transaction(function () use ($scheduleId, $now, $maxOccurrencesPerSchedule): array {
            /** @var RecurringExpense|null $schedule */
            $schedule = RecurringExpense::withoutGlobalScope('tenant')
                ->whereKey($scheduleId)
                ->lockForUpdate()
                ->first();

            if (! $schedule || $schedule->status !== RecurringExpense::STATUS_ACTIVE) {
                return ['dispatched' => 0, 'completed' => false];
            }

            $cursor = $this->calculator->toDateString($schedule->next_occurrence_date);
            if (! $cursor) {
                return ['dispatched' => 0, 'completed' => false];
            }

            $endDate = $schedule->end_date ? $this->calculator->toDateString($schedule->end_date) : null;
            if ($endDate !== null && $cursor > $endDate) {
                $schedule->forceFill([
                    'status' => RecurringExpense::STATUS_COMPLETED,
                    'completed_at' => $now,
                    'next_occurrence_date' => null,
                ])->save();

                return ['dispatched' => 0, 'completed' => true];
            }

            $localToday = $this->calculator->computeLocalToday((string) $schedule->timezone, $now);
            $dispatched = 0;

            while (
                $cursor !== null
                && $cursor <= $localToday
                && ($endDate === null || $cursor <= $endDate)
                && $dispatched < $maxOccurrencesPerSchedule
            ) {
                $reservedOccurrence = $this->reserveOccurrence($schedule, $cursor, $now);
                if ($reservedOccurrence !== null) {
                    ProcessRecurringExpenseOccurrenceJob::dispatch($reservedOccurrence->id)->afterCommit();
                    $dispatched++;
                }

                $cursor = $this->calculator->computeNextOccurrenceAfter($schedule, $cursor);
            }

            $completed = false;
            if ($cursor === null) {
                $schedule->forceFill([
                    'status' => RecurringExpense::STATUS_COMPLETED,
                    'completed_at' => $now,
                    'next_occurrence_date' => null,
                ])->save();
                $completed = true;
            } else {
                $schedule->forceFill([
                    'next_occurrence_date' => $cursor,
                ])->save();
            }

            return [
                'dispatched' => $dispatched,
                'completed' => $completed,
            ];
        });
    }

    /**
     * Reserve an occurrence row guarded by database unique constraint (recurring_expense_id, occurrence_date).
     * Returns the newly created occurrence only if it still needs execution.
     */
    private function reserveOccurrence(
        RecurringExpense $schedule,
        string $occurrenceDate,
        Carbon $now
    ): ?RecurringExpenseOccurrence {
        $existing = RecurringExpenseOccurrence::withoutGlobalScope('tenant')
            ->where('recurring_expense_id', $schedule->id)
            ->whereDate('occurrence_date', $occurrenceDate)
            ->first();

        if ($existing) {
            return null;
        }

        try {
            return DB::transaction(function () use ($schedule, $occurrenceDate, $now): RecurringExpenseOccurrence {
                return RecurringExpenseOccurrence::create([
                    'tenant_id' => (string) $schedule->tenant_id,
                    'store_id' => $schedule->store_id,
                    'recurring_expense_id' => $schedule->id,
                    'expense_id' => null,
                    'occurrence_date' => $occurrenceDate,
                    'status' => RecurringExpenseOccurrence::STATUS_PENDING,
                    'attempt_count' => 0,
                    'amount_snapshot' => (float) $schedule->amount,
                    'title_snapshot' => $schedule->title,
                    'correlation_id' => (string) Str::uuid(),
                    'scheduled_for_at' => $now,
                ]);
            });
        } catch (QueryException $e) {
            // Duplicate key race between concurrent workers: safe idempotent no-op.
            if ($this->isUniqueConstraintViolation($e)) {
                return null;
            }

            throw $e;
        }
    }

    private function isUniqueConstraintViolation(QueryException $e): bool
    {
        $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode() ?? '');
        $driverCode = (int) ($e->errorInfo[1] ?? 0);

        return $sqlState === '23000'
            || $sqlState === '23505'
            || $driverCode === 1062
            || $driverCode === 19
            || str_contains(strtolower($e->getMessage()), 'unique');
    }
}
