<?php

namespace App\Services\RecurringExpense;

use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\RecurringExpense;
use App\Models\RecurringExpenseOccurrence;
use App\Models\SystemNotification;
use App\Models\User;
use App\Models\Warehouse;
use App\Repositories\ExpenseRepository;
use App\Services\Lifecycle\LifecycleAuditService;
use App\Services\NotificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RecurringExpenseExecutionService
{
    public function __construct(
        private ExpenseRepository $expenseRepository,
        private RecurringExpenseScheduleCalculator $calculator,
        private LifecycleAuditService $auditService,
        private NotificationService $notificationService
    ) {
    }

    /**
     * Execute a single reserved occurrence idempotently inside a transaction.
     *
     * @return array{status: string, occurrence: RecurringExpenseOccurrence|null, expense: Expense|null, message: string}
     */
    public function executeOccurrence(
        int $occurrenceId,
        bool $rethrowOnFailure = true,
        ?User $manualActor = null,
        ?string $correlationId = null
    ): array {
        $resolvedCorrId = $correlationId ?: (string) Str::uuid();

        try {
            $result = DB::transaction(function () use ($occurrenceId, $manualActor, $resolvedCorrId): array {
                /** @var RecurringExpenseOccurrence|null $occ */
                $occ = RecurringExpenseOccurrence::withoutGlobalScope('tenant')
                    ->whereKey($occurrenceId)
                    ->lockForUpdate()
                    ->first();

                if (! $occ) {
                    return [
                        'status' => 'not_found',
                        'occurrence' => null,
                        'expense' => null,
                        'message' => 'Occurrence record not found.',
                    ];
                }

                // Strictly idempotent exit if already linked to a generated expense
                if ($occ->expense_id !== null || $occ->status === RecurringExpenseOccurrence::STATUS_GENERATED) {
                    $existingExpense = $occ->expense_id
                        ? Expense::withoutGlobalScope('tenant')->find($occ->expense_id)
                        : null;

                    return [
                        'status' => 'already_generated',
                        'occurrence' => $occ,
                        'expense' => $existingExpense,
                        'message' => 'Expense was already generated for this occurrence.',
                    ];
                }

                /** @var RecurringExpense|null $schedule */
                $schedule = RecurringExpense::withoutGlobalScope('tenant')
                    ->whereKey($occ->recurring_expense_id)
                    ->lockForUpdate()
                    ->first();

                if (! $schedule) {
                    throw new \RuntimeException('Parent recurring expense schedule no longer exists.');
                }

                $occurrenceDate = $this->calculator->toDateString($occ->occurrence_date);
                if (! $occurrenceDate || ! $this->calculator->isWithinActiveBounds($schedule, $occurrenceDate)) {
                    $occ->forceFill([
                        'status' => RecurringExpenseOccurrence::STATUS_SKIPPED,
                        'error_message' => 'Skipped because occurrence date is outside schedule start/end bounds.',
                        'last_attempted_at' => now(),
                    ])->save();

                    return [
                        'status' => 'skipped',
                        'occurrence' => $occ->fresh(),
                        'expense' => null,
                        'message' => 'Occurrence skipped because date is outside schedule bounds.',
                    ];
                }

                // Automated queue execution and manual retries must honor pause/cancel;
                // schedules marked completed when their final due occurrence was queued remain eligible within start/end bounds.
                $allowedStatuses = [RecurringExpense::STATUS_ACTIVE, RecurringExpense::STATUS_COMPLETED];

                if (! in_array($schedule->status, $allowedStatuses, true)) {
                    if ($manualActor === null) {
                        $occ->forceFill([
                            'status' => RecurringExpenseOccurrence::STATUS_SKIPPED,
                            'error_message' => "Skipped because schedule status is {$schedule->status}.",
                            'last_attempted_at' => now(),
                        ])->save();

                        return [
                            'status' => 'skipped',
                            'occurrence' => $occ->fresh(),
                            'expense' => null,
                            'message' => "Occurrence skipped because schedule is {$schedule->status}.",
                        ];
                    }

                    throw new \RuntimeException("Cannot retry occurrence while schedule is {$schedule->status}.");
                }

                // Validate foreign entities at execution time so invalid state becomes observable & recoverable
                $category = ExpenseCategory::withoutGlobalScope('tenant')
                    ->where('id', $schedule->expense_category_id)
                    ->where('tenant_id', $schedule->tenant_id)
                    ->first();
                if (! $category) {
                    throw new \RuntimeException("Expense category #{$schedule->expense_category_id} not found for tenant.");
                }

                $warehouseId = $schedule->warehouse_id;
                if ($warehouseId !== null) {
                    $warehouseExists = Warehouse::withoutGlobalScope('tenant')
                        ->where('id', $warehouseId)
                        ->where('tenant_id', $schedule->tenant_id)
                        ->exists();
                    if (! $warehouseExists) {
                        throw new \RuntimeException("Warehouse #{$warehouseId} not found for tenant.");
                    }
                }

                $occ->forceFill([
                    'status' => RecurringExpenseOccurrence::STATUS_PROCESSING,
                    'last_attempted_at' => now(),
                    'correlation_id' => $occ->correlation_id ?: $resolvedCorrId,
                ])->save();

                $expenseDetails = trim((string) ($schedule->description ?? ''));
                if ($expenseDetails === '' && ! empty($schedule->notes)) {
                    $expenseDetails = trim((string) $schedule->notes);
                }

                $expense = $this->expenseRepository->storeGeneratedExpense([
                    'date' => $occurrenceDate,
                    'warehouse_id' => $warehouseId,
                    'expense_category_id' => $schedule->expense_category_id,
                    'user_id' => $schedule->assigned_user_id,
                    'title' => $occ->title_snapshot ?: $schedule->title,
                    'amount' => (float) $occ->amount_snapshot,
                    'details' => $expenseDetails !== '' ? $expenseDetails : null,
                ], (string) $schedule->tenant_id);

                $occ->forceFill([
                    'expense_id' => $expense->id,
                    'status' => RecurringExpenseOccurrence::STATUS_GENERATED,
                    'attempt_count' => (int) $occ->attempt_count + 1,
                    'executed_at' => now(),
                    'last_attempted_at' => now(),
                    'error_message' => null,
                    'correlation_id' => $occ->correlation_id ?: $resolvedCorrId,
                ])->save();

                $lastGen = $this->calculator->toDateString($schedule->last_generated_date);
                $scheduleUpdates = [
                    'last_error_at' => null,
                    'last_error_message' => null,
                ];
                if ($lastGen === null || $occurrenceDate > $lastGen) {
                    $scheduleUpdates['last_generated_date'] = $occurrenceDate;
                }
                $schedule->forceFill($scheduleUpdates)->save();

                $this->auditService->record(
                    entityType: 'recurring_expense',
                    entityId: $schedule->id,
                    action: $manualActor ? 'recurring_occurrence_retried' : 'recurring_generated',
                    actor: $manualActor,
                    tenantId: (string) $schedule->tenant_id,
                    storeId: $schedule->store_id ? (int) $schedule->store_id : null,
                    entityReference: $expense->reference_code ?: $schedule->title,
                    reason: $manualActor
                        ? "Manual retry generated expense {$expense->reference_code} for {$occurrenceDate}"
                        : "Automatic schedule generated expense {$expense->reference_code} for {$occurrenceDate}",
                    beforeValues: null,
                    afterValues: [
                        'occurrence_id' => $occ->id,
                        'occurrence_date' => $occurrenceDate,
                        'expense_id' => $expense->id,
                        'reference_code' => $expense->reference_code,
                        'amount' => (float) $expense->amount,
                        'title' => $expense->title,
                    ],
                    relatedTransactionIds: [
                        'recurring_expense_id' => $schedule->id,
                        'occurrence_id' => $occ->id,
                        'expense_id' => $expense->id,
                    ],
                    correlationId: $occ->correlation_id ?: $resolvedCorrId,
                    record: $schedule
                );

                return [
                    'status' => 'generated',
                    'occurrence' => $occ->fresh(),
                    'expense' => $expense,
                    'schedule' => $schedule->fresh(),
                    'message' => 'Recurring expense generated successfully.',
                ];
            });

            if ($result['status'] === 'generated' && isset($result['schedule'], $result['expense'])) {
                /** @var RecurringExpense $schedule */
                $schedule = $result['schedule'];
                /** @var Expense $expense */
                $expense = $result['expense'];
                $this->notificationService->notify([
                    'tenant_id' => $schedule->tenant_id,
                    'store_id' => $schedule->store_id,
                    'category' => SystemNotification::CATEGORY_FINANCE,
                    'event_type' => 'recurring_expense_generated',
                    'priority' => SystemNotification::PRIORITY_NORMAL,
                    'title' => 'Recurring Expense Recorded',
                    'message' => sprintf(
                        'Recurring expense "%s" (%s) generated expense %s for %s.',
                        $expense->title ?: ('#' . $schedule->id),
                        number_format((float) ($expense->amount ?? 0), 2),
                        $expense->reference_code ?: ('#' . $expense->id),
                        $this->calculator->toDateString($expense->date) ?: ''
                    ),
                    'action_url' => '/user/recurring-expenses',
                    'entity_type' => 'expense',
                    'entity_id' => $expense->id,
                    'required_permission' => 'manage_expenses',
                ]);
            }

            return $result;
        } catch (\Throwable $e) {
            $this->recordFailureOutsideTransaction($occurrenceId, $e, $manualActor, $resolvedCorrId);

            if ($rethrowOnFailure) {
                throw $e;
            }

            return [
                'status' => 'failed',
                'occurrence' => RecurringExpenseOccurrence::withoutGlobalScope('tenant')->find($occurrenceId),
                'expense' => null,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function recordFailureOutsideTransaction(
        int $occurrenceId,
        \Throwable $e,
        ?User $actor = null,
        ?string $correlationId = null
    ): void {
        $message = mb_substr(trim($e->getMessage()) ?: 'Unexpected execution failure.', 0, 1000);

        try {
            $occ = RecurringExpenseOccurrence::withoutGlobalScope('tenant')->find($occurrenceId);
            if (! $occ || $occ->expense_id !== null || $occ->status === RecurringExpenseOccurrence::STATUS_GENERATED) {
                return;
            }

            $occ->forceFill([
                'status' => RecurringExpenseOccurrence::STATUS_FAILED,
                'attempt_count' => (int) $occ->attempt_count + 1,
                'last_attempted_at' => now(),
                'error_message' => $message,
            ])->save();

            $schedule = RecurringExpense::withoutGlobalScope('tenant')->find($occ->recurring_expense_id);
            if ($schedule) {
                $schedule->forceFill([
                    'last_error_at' => now(),
                    'last_error_message' => $message,
                ])->save();

                $this->auditService->record(
                    entityType: 'recurring_expense',
                    entityId: $schedule->id,
                    action: 'recurring_failed',
                    actor: $actor,
                    tenantId: (string) $schedule->tenant_id,
                    storeId: $schedule->store_id ? (int) $schedule->store_id : null,
                    entityReference: $schedule->title,
                    reason: $message,
                    beforeValues: null,
                    afterValues: [
                        'occurrence_id' => $occ->id,
                        'occurrence_date' => $this->calculator->toDateString($occ->occurrence_date),
                        'attempt_count' => (int) $occ->attempt_count,
                        'error_message' => $message,
                    ],
                    relatedTransactionIds: [
                        'recurring_expense_id' => $schedule->id,
                        'occurrence_id' => $occ->id,
                    ],
                    correlationId: $correlationId ?: $occ->correlation_id,
                    record: $schedule
                );
            }
        } catch (\Throwable) {
            // Never mask the original failure if failure logging itself fails.
        }
    }
}
