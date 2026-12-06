<?php

namespace App\Console\Commands;

use App\Services\Subscription\SubscriptionReminderService;
use Illuminate\Console\Command;

class SendSubscriptionRemindersCommand extends Command
{
    protected $signature = 'subscriptions:send-reminders
        {--dry-run : Evaluate due reminders without sending emails or writing logs}
        {--force : Run even when subscription.reminders_enabled is false}
        {--timezone= : Override the evaluation timezone}';

    protected $description = 'Dispatch idempotent subscription lifecycle and renewal reminders';

    public function handle(SubscriptionReminderService $reminderService): int
    {
        if (! $this->option('force') && ! config('subscription.reminders_enabled', false)) {
            $this->info('Subscription reminders are disabled (subscription.reminders_enabled = false). Use --force to override.');

            return self::SUCCESS;
        }

        $dryRun   = (bool) $this->option('dry-run');
        $timezone = $this->option('timezone') ?: null;

        $stats = $reminderService->dispatchDueReminders($dryRun, $timezone);

        $this->info(sprintf(
            'Subscription reminders [%s, tz=%s]: evaluated=%d, sent=%d, retried=%d, failed=%d, skipped=%d',
            $stats['dry_run'] ? 'DRY-RUN' : 'LIVE',
            $stats['timezone'],
            $stats['evaluated'],
            $stats['sent'],
            $stats['retried'],
            $stats['failed'],
            $stats['skipped']
        ));

        return self::SUCCESS;
    }
}
