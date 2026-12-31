<?php

namespace App\Console\Commands;

use App\Services\AI\Memory\ConversationMemoryService;
use Illuminate\Console\Command;

class PurgeExpiredAiDataCommand extends Command
{
    protected $signature = 'ai:purge-expired {--days= : Override configured retention days}';
    protected $description = 'Purge expired AI Copilot conversations, aged logs, and stale action proposals per retention policy';

    public function handle(ConversationMemoryService $memoryService): int
    {
        $daysOpt = $this->option('days');
        $days = is_numeric($daysOpt) ? (int) $daysOpt : null;

        $stats = $memoryService->purgeExpired($days);

        $this->info(sprintf(
            'AI Retention Purge Complete: conversations=%d, usage_logs=%d, error_logs=%d, expired_proposals=%d',
            $stats['conversations_purged'],
            $stats['usage_logs_purged'],
            $stats['error_logs_purged'],
            $stats['proposals_marked_expired']
        ));

        return self::SUCCESS;
    }
}
