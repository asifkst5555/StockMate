<?php

namespace App\Console\Commands;

use App\Services\Reporting\ReportScheduleService;
use Illuminate\Console\Command;

class ProcessScheduledReportsCommand extends Command
{
    protected $signature = 'reports:process-scheduled';

    protected $description = 'Dispatch due scheduled custom reports safely without duplicate runs';

    public function handle(ReportScheduleService $scheduleService): int
    {
        $count = $scheduleService->dispatchDueSchedules();
        $this->info("Dispatched {$count} scheduled report(s).");

        return self::SUCCESS;
    }
}
