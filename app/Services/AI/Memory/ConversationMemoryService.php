<?php

namespace App\Services\AI\Memory;

use App\Models\AI\AiActionProposal;
use App\Models\AI\AiConversation;
use App\Models\AI\AiErrorLog;
use App\Models\AI\AiMessage;
use App\Models\AI\AiUsageLog;
use App\Services\AI\Config\AIConfigurationService;
use App\Services\AI\DTO\AIRequestDTO;
use App\Services\AI\Providers\AIFallbackManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class ConversationMemoryService
{
    public function __construct(
        private readonly AIFallbackManager $fallbackManager,
        private readonly AIConfigurationService $configService,
    ) {
    }

    /**
     * Build a token-budgeted recent message window strictly belonging to this conversation.
     *
     * @return array<int, array{role: string, content: string}>
     */
    public function buildContextMessages(AiConversation $conversation, ?int $tokenBudget = null, ?int $messageLimit = null): array
    {
        $window = $messageLimit !== null
            ? max(2, $messageLimit)
            : max(2, (int) config('ai.memory.recent_message_window', 10));
        $maxTokens = $tokenBudget ?? 3000;

        $recent = AiMessage::where('ai_conversation_id', $conversation->id)
            ->whereIn('role', ['user', 'assistant'])
            ->orderByDesc('id')
            ->limit($window)
            ->get()
            ->reverse()
            ->values();

        $selected = [];
        $usedTokens = 0;

        // Walk newest -> oldest so newest context always stays within token budget
        foreach ($recent->reverse() as $msg) {
            $content = (string) $msg->content;
            $estTokens = max(1, (int) ceil(mb_strlen($content) / 4));
            if (! empty($selected) && ($usedTokens + $estTokens) > $maxTokens) {
                break;
            }
            $selected[] = [
                'role' => $msg->role,
                'content' => $content,
            ];
            $usedTokens += $estTokens;
        }

        return array_reverse($selected);
    }

    public function shouldSummarize(AiConversation $conversation): bool
    {
        $threshold = max(4, (int) config('ai.memory.summarize_after_messages', 16));
        $window = max(2, (int) config('ai.memory.recent_message_window', 10));
        $afterId = (int) ($conversation->summary_through_message_id ?? 0);

        $unsummarizedCount = AiMessage::where('ai_conversation_id', $conversation->id)
            ->whereIn('role', ['user', 'assistant'])
            ->where('id', '>', $afterId)
            ->count();

        return $unsummarizedCount >= $threshold && $unsummarizedCount > $window;
    }

    /**
     * Compress messages prior to the recent window into rolling_summary, keeping tenant & conversation strictly isolated.
     */
    public function summarizeNow(AiConversation $conversation): bool
    {
        $window = max(2, (int) config('ai.memory.recent_message_window', 10));
        $afterId = (int) ($conversation->summary_through_message_id ?? 0);

        $eligible = AiMessage::where('ai_conversation_id', $conversation->id)
            ->whereIn('role', ['user', 'assistant'])
            ->where('id', '>', $afterId)
            ->orderBy('id')
            ->get();

        if ($eligible->count() <= $window) {
            return false;
        }

        $toSummarize = $eligible->slice(0, $eligible->count() - $window)->values();
        $lastId = (int) $toSummarize->last()->id;

        $transcript = $toSummarize->map(fn (AiMessage $m) => strtoupper($m->role) . ': ' . Str::limit((string) $m->content, 500, '...'))
            ->implode("\n");

        $existingSummary = trim((string) ($conversation->rolling_summary ?? ''));
        $prompt = "Existing summary:\n" . ($existingSummary !== '' ? $existingSummary : '(none)') .
            "\n\nNew conversation turns to merge concisely (preserve facts, numbers, decisions; max 220 words):\n" . $transcript;

        try {
            $res = $this->fallbackManager->dispatchChat(
                new AIRequestDTO(
                    model: '',
                    systemPrompt: 'Summarize store assistant conversation turns concisely in clear bullet points. Preserve exact figures and commitments.',
                    messages: [['role' => 'user', 'content' => $prompt]],
                    temperature: 0.1,
                    maxTokens: 350,
                    timeoutSeconds: 20,
                    featureKey: 'summarization',
                ),
                [
                    'tenant_id' => $conversation->tenant_id,
                    'store_id' => $conversation->store_id,
                    'user_id' => $conversation->user_id,
                    'conversation_id' => $conversation->id,
                    'agent_key' => 'summarizer',
                ]
            );
            $summaryText = trim($res->content);
        } catch (\Throwable) {
            // Deterministic extractive fallback so summarization never blocks or loses history
            $summaryText = trim(($existingSummary !== '' ? $existingSummary . "\n" : '') . $toSummarize
                ->where('role', 'user')
                ->map(fn (AiMessage $m) => '- ' . Str::limit((string) $m->content, 120))
                ->implode("\n"));
        }

        $conversation->rolling_summary = Str::limit($summaryText, 4000, '...');
        $conversation->summary_through_message_id = $lastId;
        $conversation->save();

        return true;
    }

    /**
     * Purge expired conversations and aged logs according to configured retention policy.
     * Note: Never deletes active conversations when AI access is disabled by SaaS plan/settings.
     *
     * @return array<string, int>
     */
    public function purgeExpired(?int $retentionDays = null): array
    {
        $days = $retentionDays !== null
            ? max(1, $retentionDays)
            : $this->configService->int('ai_security_retention_days', 'ai.memory.retention_days', 90, 1);
        $cutoff = now()->subDays($days);

        $deletedConversations = 0;
        if (Schema::hasTable('ai_conversations')) {
            $expiredIds = AiConversation::whereNotNull('expires_at')
                ->where('expires_at', '<=', now())
                ->pluck('id')
                ->all();

            if (! empty($expiredIds)) {
                DB::transaction(function () use ($expiredIds, &$deletedConversations) {
                    AiMessage::whereIn('ai_conversation_id', $expiredIds)->delete();
                    $deletedConversations = AiConversation::whereIn('id', $expiredIds)->delete();
                });
            }
        }

        $deletedUsageLogs = Schema::hasTable('ai_usage_logs')
            ? AiUsageLog::where('created_at', '<', $cutoff)->delete()
            : 0;

        $deletedErrorLogs = Schema::hasTable('ai_error_logs')
            ? AiErrorLog::where('created_at', '<', $cutoff)->delete()
            : 0;

        $expiredProposals = Schema::hasTable('ai_action_proposals')
            ? AiActionProposal::where('status', AiActionProposal::STATUS_PENDING)
                ->where('expires_at', '<=', now())
                ->update(['status' => AiActionProposal::STATUS_EXPIRED])
            : 0;

        return [
            'conversations_purged' => (int) $deletedConversations,
            'usage_logs_purged' => (int) $deletedUsageLogs,
            'error_logs_purged' => (int) $deletedErrorLogs,
            'proposals_marked_expired' => (int) $expiredProposals,
        ];
    }
}
