<?php

namespace App\Jobs;

use App\Models\ExportJob;
use App\Models\User;
use App\Services\Reporting\CustomExportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateCustomExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 45;

    public function __construct(public int $exportJobId, public int $actorUserId)
    {
        $this->onConnection('database');
    }

    public function handle(CustomExportService $exportService): void
    {
        $exportJob = ExportJob::withoutGlobalScope('tenant')->findOrFail($this->exportJobId);
        $actor = User::withoutGlobalScope('tenant')->findOrFail($this->actorUserId);

        $exportService->processExportJob($exportJob, $actor);
    }
}
