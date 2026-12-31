<?php

namespace App\Jobs\AI;

use App\Models\AI\AiConversation;
use App\Services\AI\Memory\ConversationMemoryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class SummarizeAIConversationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 45;

    public function __construct(public readonly int $conversationId)
    {
    }

    public function handle(ConversationMemoryService $memoryService): void
    {
        $conversation = AiConversation::find($this->conversationId);
        if (! $conversation || $conversation->status !== AiConversation::STATUS_ACTIVE) {
            return;
        }

        if ($memoryService->shouldSummarize($conversation)) {
            $memoryService->summarizeNow($conversation);
        }
    }
}
