<?php

namespace App\Console\Commands;

use App\Services\RecurringExpense\RecurringExpenseSchedulerService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class ProcessRecurringExpensesCommand extends Command
{
    protected $signature = 'recurring-expenses:process
        {--batch=100 : Maximum active due schedules to inspect per run}
        {--max-per-schedule=31 : Maximum missed/due occurrences to dispatch per schedule in a single run}
        {--date= : Optional UTC reference date/timestamp override (testing/recovery)}';

    protected $description = 'Dispatch due recurring expense occurrences safely with duplicate protection';

    public function handle(RecurringExpenseSchedulerService $schedulerService): int
    {
        $batch = max(1, (int) $this->option('batch'));
        $maxPerSchedule = max(1, (int) $this->option('max-per-schedule'));
        $dateOpt = $this->option('date');
        $now = $dateOpt ? Carbon::parse((string) $dateOpt, 'UTC') : Carbon::now('UTC');

        $stats = $schedulerService->dispatchDueOccurrences($now, $batch, $maxPerSchedule);

        $this->info(sprintf(
            'Checked %d schedule(s), dispatched %d occurrence(s), completed %d schedule(s).',
            $stats['schedules_checked'],
            $stats['occurrences_dispatched'],
            $stats['schedules_completed']
        ));

        return self::SUCCESS;
    }
}
