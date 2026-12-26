<?php

namespace App\Jobs;

use App\Models\RecurringExpenseOccurrence;
use App\Services\RecurringExpense\RecurringExpenseExecutionService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessRecurringExpenseOccurrenceJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [10, 30, 60];

    public function __construct(public readonly int $occurrenceId)
    {
    }

    public function handle(RecurringExpenseExecutionService $executionService): void
    {
        $executionService->executeOccurrence($this->occurrenceId, true);
    }

    public function failed(\Throwable $exception): void
    {
        try {
            $occ = RecurringExpenseOccurrence::withoutGlobalScope('tenant')->find($this->occurrenceId);
            if (
                $occ
                && $occ->expense_id === null
                && ! in_array($occ->status, [
                    RecurringExpenseOccurrence::STATUS_GENERATED,
                    RecurringExpenseOccurrence::STATUS_FAILED,
                    RecurringExpenseOccurrence::STATUS_SKIPPED,
                ], true)
            ) {
                app(RecurringExpenseExecutionService::class)->recordFailureOutsideTransaction(
                    $this->occurrenceId,
                    $exception
                );
            }
        } catch (\Throwable) {
            // Preserve queue failed_jobs handling cleanly.
        }
    }
}
