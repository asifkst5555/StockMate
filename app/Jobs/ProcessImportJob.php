<?php

namespace App\Jobs;

use App\Models\ImportJob;
use App\Models\User;
use App\Services\Importing\ImportOrchestratorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 45;

    public function __construct(public int $importJobId, public int $actorUserId)
    {
        $this->onConnection('database');
    }

    public function handle(ImportOrchestratorService $orchestrator): void
    {
        $job = ImportJob::withoutGlobalScope('tenant')->findOrFail($this->importJobId);
        $actor = User::withoutGlobalScope('tenant')->findOrFail($this->actorUserId);

        $orchestrator->processImportJob($job, $actor);
    }
}
