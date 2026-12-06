<?php

namespace App\Console\Commands;

use App\Models\ExportJob;
use App\Services\Reporting\CustomExportService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class PurgeExpiredExportsCommand extends Command
{
    protected $signature = 'exports:purge-expired';

    protected $description = 'Delete expired custom export files from protected storage';

    public function handle(): int
    {
        $expired = ExportJob::withoutGlobalScope('tenant')
            ->where('status', ExportJob::STATUS_COMPLETED)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->get();

        $purged = 0;
        foreach ($expired as $job) {
            $disk = $job->disk ?: CustomExportService::DISK;
            if ($job->file_path && Storage::disk($disk)->exists($job->file_path)) {
                Storage::disk($disk)->delete($job->file_path);
            }
            $job->update(['status' => ExportJob::STATUS_EXPIRED]);
            $purged++;
        }

        $this->info("Purged {$purged} expired export(s).");

        return self::SUCCESS;
    }
}
