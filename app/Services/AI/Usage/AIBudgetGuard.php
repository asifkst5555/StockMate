<?php

namespace App\Services\AI\Usage;

use App\Models\AI\AiBudgetRule;
use App\Models\AI\AiUsageLog;
use App\Models\SadminSetting;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Security\AiUserAccessService;
use App\Services\PlanFeatureService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AIBudgetGuard
{
    public function __construct(private readonly PlanFeatureService $planFeatureService)
    {
    }

    /**
     * Assert that global kill-switches, subscription entitlements, and active budget/quota rules permit this request.
     * Note: Blocking access NEVER deletes historical conversations or usage logs.
     */
    public function assertAllowed(AICopilotContext $context, string $featureKey = 'copilot_chat'): void
    {
        if (! (bool) config('ai.enabled', true)) {
            throw new AIProviderException('AI Copilot is globally disabled.', 503, 'ai_globally_disabled');
        }

        if (Schema::hasTable('sadmin_settings')) {
            $settingEnabled = SadminSetting::where('key', 'ai_copilot_enabled')->value('value');
            if ($settingEnabled === '0' || $settingEnabled === 'false') {
                throw new AIProviderException('AI Copilot is currently disabled by administrator.', 503, 'ai_globally_disabled');
            }
        }

        if (! $context->isSuperAdmin) {
            $requiredEntitlement = match (true) {
                str_starts_with($featureKey, 'voice_') => 'ai_voice',
                $featureKey === 'ai_actions' => 'ai_actions',
                default => 'ai_copilot',
            };

            if (! $this->planFeatureService->hasFeature($context->user, $requiredEntitlement)) {
                throw new AIProviderException(
                    "Your current subscription plan does not include access to {$requiredEntitlement}.",
                    403,
                    'plan_entitlement_required'
                );
            }

            /** @var AiUserAccessService $userAccess */
            $userAccess = app(AiUserAccessService::class);
            if (! $userAccess->isCopilotEnabledFor($context->user)) {
                throw new AIProviderException(
                    'AI Copilot access is disabled for your user account.',
                    403,
                    'ai_user_disabled'
                );
            }
            if (str_starts_with($featureKey, 'voice_') && ! $userAccess->isVoiceEnabledFor($context->user)) {
                throw new AIProviderException(
                    'Voice AI access is disabled for your user account.',
                    403,
                    'ai_voice_user_disabled'
                );
            }
        }

        if (! Schema::hasTable('ai_budget_rules') || ! Schema::hasTable('ai_usage_logs')) {
            return;
        }

        $subscription = $context->isSuperAdmin ? null : $this->planFeatureService->resolveActiveSubscription($context->user);
        $planId = $subscription?->plan_id ? (string) $subscription->plan_id : null;

        $rules = AiBudgetRule::where('is_active', true)->get()->filter(function (AiBudgetRule $rule) use ($context, $planId) {
            return match ($rule->scope_type) {
                AiBudgetRule::SCOPE_GLOBAL => true,
                AiBudgetRule::SCOPE_TENANT => (string) $rule->scope_id === (string) $context->tenantId,
                AiBudgetRule::SCOPE_USER => (string) $rule->scope_id === (string) $context->user->id,
                AiBudgetRule::SCOPE_PLAN => $planId !== null && (string) $rule->scope_id === $planId,
                default => false,
            };
        });

        foreach ($rules as $rule) {
            $this->evaluateRule($rule, $context, $featureKey);
        }
    }

    private function evaluateRule(AiBudgetRule $rule, AICopilotContext $context, string $featureKey): void
    {
        $baseQuery = AiUsageLog::where('status', '!=', AiUsageLog::STATUS_BUDGET_BLOCKED);

        if ($rule->scope_type === AiBudgetRule::SCOPE_TENANT || $rule->scope_type === AiBudgetRule::SCOPE_PLAN) {
            $baseQuery->where('tenant_id', $context->tenantId);
        } elseif ($rule->scope_type === AiBudgetRule::SCOPE_USER) {
            $baseQuery->where('user_id', $context->user->id);
        }

        $monthStart = now()->startOfMonth();
        $dayStart = now()->startOfDay();

        // 1. Monthly USD Cost Limit
        if ($rule->monthly_budget_usd !== null && $rule->monthly_budget_usd > 0) {
            $spentUsd = (float) (clone $baseQuery)->where('created_at', '>=', $monthStart)->sum('estimated_cost_usd');
            $pct = ($spentUsd / $rule->monthly_budget_usd) * 100;

            if ($spentUsd >= $rule->monthly_budget_usd) {
                $this->recordBlockedAndThrow($rule, $context, $featureKey, 'Monthly AI USD budget cap reached.');
            }
            $this->maybeTriggerAlert($rule, $pct, $spentUsd, $rule->monthly_budget_usd, $context);
        }

        // 2. Monthly Token Limit
        if ($rule->monthly_token_limit !== null && $rule->monthly_token_limit > 0) {
            $usedTokens = (int) (clone $baseQuery)
                ->where('created_at', '>=', $monthStart)
                ->selectRaw('COALESCE(SUM(tokens_in + tokens_out), 0) as total_tokens')
                ->value('total_tokens');
            $pct = ($usedTokens / $rule->monthly_token_limit) * 100;

            if ($usedTokens >= $rule->monthly_token_limit) {
                $this->recordBlockedAndThrow($rule, $context, $featureKey, 'Monthly AI token quota exceeded.');
            }
            $this->maybeTriggerAlert($rule, $pct, $usedTokens, $rule->monthly_token_limit, $context);
        }

        // 3. Daily Request Count Limit
        if ($rule->daily_request_limit !== null && $rule->daily_request_limit > 0) {
            $dailyRequests = (int) (clone $baseQuery)->where('created_at', '>=', $dayStart)->count();
            if ($dailyRequests >= $rule->daily_request_limit) {
                $this->recordBlockedAndThrow($rule, $context, $featureKey, 'Daily AI request limit reached.');
            }
        }

        // 4. Daily Voice Minutes Limit
        if (str_starts_with($featureKey, 'voice_') && $rule->daily_voice_minutes_limit !== null && $rule->daily_voice_minutes_limit > 0) {
            $voiceSeconds = (float) (clone $baseQuery)->where('created_at', '>=', $dayStart)->sum('audio_seconds');
            if (($voiceSeconds / 60.0) >= $rule->daily_voice_minutes_limit) {
                $this->recordBlockedAndThrow($rule, $context, $featureKey, 'Daily AI voice quota reached.');
            }
        }
    }

    private function recordBlockedAndThrow(AiBudgetRule $rule, AICopilotContext $context, string $featureKey, string $message): void
    {
        if (! $rule->hard_stop) {
            Log::warning('ai.budget.soft_limit_exceeded', [
                'rule_id' => $rule->id,
                'scope' => $rule->scope_type,
                'tenant_id' => $context->tenantId,
                'message' => $message,
            ]);

            return;
        }

        AiUsageLog::create([
            'tenant_id' => $context->tenantId,
            'store_id' => $context->storeId,
            'user_id' => $context->user->id,
            'feature_key' => $featureKey,
            'provider' => 'policy_guard',
            'model' => "{$rule->scope_type}:{$rule->scope_id}",
            'status' => AiUsageLog::STATUS_BUDGET_BLOCKED,
            'error_code' => 'budget_exceeded',
            'created_at' => now(),
        ]);

        throw new AIProviderException($message, 429, 'budget_exceeded');
    }

    private function maybeTriggerAlert(
        AiBudgetRule $rule,
        float $pct,
        float $used,
        float $limit,
        AICopilotContext $context
    ): void {
        $threshold = max(1, min(100, (int) ($rule->alert_threshold_pct ?? 80)));
        if ($pct < $threshold) {
            return;
        }

        $dedupeKey = "ai:budget_alert:{$rule->id}:" . now()->format('Y-m-d');
        if (! Cache::add($dedupeKey, true, 86400)) {
            return;
        }

        Log::warning('ai.budget.threshold_reached', [
            'rule_id' => $rule->id,
            'scope_type' => $rule->scope_type,
            'scope_id' => $rule->scope_id,
            'tenant_id' => $context->tenantId,
            'usage_pct' => round($pct, 2),
            'used' => $used,
            'limit' => $limit,
        ]);
    }
}
