<?php

namespace App\Console;

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;
use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Console\Output\BufferedOutput;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * Hostinger Business Hosting compatible:
     * - Executes via in-process Artisan::call() callbacks because proc_open is disabled in PHP
     * - Short-running database queue worker (--stop-when-empty --max-time=50)
     * - withoutOverlapping(2) prevents duplicate concurrent runs via cache mutex
     * - Retries up to 3 times with 10s backoff; failures logged to failed_jobs
     */
    protected function schedule(Schedule $schedule): void
    {
        $this->scheduleInProcess(
            $schedule,
            'queue-work-database',
            'queue:work',
            [
                'connection' => 'database',
                '--stop-when-empty' => true,
                '--max-time' => 50,
                '--timeout' => 45,
                '--tries' => 3,
                '--backoff' => 10,
            ],
            storage_path('logs/queue-cron.log')
        )
            ->everyMinute()
            ->withoutOverlapping(2)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'queue-prune-failed',
            'queue:prune-failed',
            ['--hours' => 168]
        )
            ->dailyAt('02:30')
            ->withoutOverlapping(10)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'sanctum-prune-expired',
            'sanctum:prune-expired',
            ['--hours' => 24]
        )
            ->dailyAt('03:00')
            ->withoutOverlapping(10)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'subscriptions-send-reminders',
            'subscriptions:send-reminders'
        )
            ->dailyAt('08:00')
            ->timezone((string) config('subscription.reminder_timezone', config('app.timezone', 'UTC')))
            ->withoutOverlapping(10)
            ->when(fn () => config('subscription.reminders_enabled', false)
                && !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'reports-process-scheduled',
            'reports:process-scheduled'
        )
            ->cron('7,22,37,52 * * * *')
            ->withoutOverlapping(10)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'exports-purge-expired',
            'exports:purge-expired'
        )
            ->hourlyAt(17)
            ->withoutOverlapping(10)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'recurring-expenses-process',
            'recurring-expenses:process',
            [
                '--batch' => 100,
                '--max-per-schedule' => 31,
            ],
            storage_path('logs/recurring-expenses-cron.log')
        )
            ->everyFiveMinutes()
            ->withoutOverlapping(5)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());

        $this->scheduleInProcess(
            $schedule,
            'ai-purge-expired',
            'ai:purge-expired',
            [],
            storage_path('logs/ai-retention-cron.log')
        )
            ->dailyAt('03:15')
            ->withoutOverlapping(10)
            ->when(fn () => !app(\App\Services\RestoreOperationalGuard::class)->isQuiescingOrQuiesced());
    }

    /**
     * Schedule an Artisan command in-process so proc_open-restricted hosts can run schedule:run.
     */
    protected function scheduleInProcess(
        Schedule $schedule,
        string $name,
        string $command,
        array $parameters = [],
        ?string $logFile = null
    ): CallbackEvent {
        return $schedule->call(function () use ($command, $parameters, $logFile): bool {
            $output = new BufferedOutput();
            $exitCode = Artisan::call($command, $parameters, $output);

            if ($logFile !== null) {
                $text = trim($output->fetch());
                if ($text !== '') {
                    @file_put_contents(
                        $logFile,
                        sprintf("[%s] %s\n", now()->toDateTimeString(), $text),
                        FILE_APPEND
                    );
                }
            }

            return $exitCode === 0;
        })->name($name);
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
