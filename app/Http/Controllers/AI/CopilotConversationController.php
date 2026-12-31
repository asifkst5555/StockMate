<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\AI\AiConversation;
use App\Models\AI\AiMessage;
use App\Models\AI\AiStoreSetting;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Orchestration\AICopilotOrchestrator;
use App\Services\AI\Providers\AIProviderException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CopilotConversationController extends AppBaseController
{
    public function __construct(private readonly AICopilotOrchestrator $orchestrator)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());
        $search = trim((string) $request->input('q', ''));

        $query = AiConversation::where('tenant_id', $context->tenantId)
            ->where('user_id', $context->user->id)
            ->where('status', AiConversation::STATUS_ACTIVE)
            ->orderByDesc('last_message_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhereHas('messages', fn ($mq) => $mq->where('content', 'like', "%{$search}%"));
            });
        }

        return $this->sendResponse($query->limit(30)->get(), 'Conversations retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['nullable', 'string', 'max:200'],
            'agent_key' => ['nullable', 'string', 'max:64'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());
        $retentionDays = app(\App\Services\AI\Config\AIConfigurationService::class)
            ->int('ai_security_retention_days', 'ai.memory.retention_days', 90, 1);

        $conversation = AiConversation::create([
            'tenant_id' => $context->tenantId,
            'store_id' => $context->storeId,
            'user_id' => $context->user->id,
            'title' => $validated['title'] ?? null,
            'agent_key' => $validated['agent_key'] ?? 'general_assistant',
            'status' => AiConversation::STATUS_ACTIVE,
            'last_message_at' => now(),
            'expires_at' => now()->addDays($retentionDays),
        ]);

        return $this->sendResponse($conversation, 'Conversation created successfully.');
    }

    public function show(string $uuid): JsonResponse
    {
        $conversation = $this->findAuthorizedConversation($uuid);

        return $this->sendResponse([
            'conversation' => $conversation,
            'messages' => $conversation->messages()->get(),
        ], 'Conversation loaded successfully.');
    }

    public function destroy(string $uuid): JsonResponse
    {
        $conversation = $this->findAuthorizedConversation($uuid);
        $conversation->status = AiConversation::STATUS_ARCHIVED;
        $conversation->save();

        return $this->sendSuccess('Conversation archived successfully.');
    }

    public function sendMessage(Request $request, string $uuid): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'current_path' => ['nullable', 'string', 'max:255'],
            'page_title' => ['nullable', 'string', 'max:180'],
            'language' => ['nullable', 'string', 'in:auto,en,bn'],
            'voice_mode' => ['nullable', 'boolean'],
        ]);

        $conversation = $this->findAuthorizedConversation($uuid);
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user(), $validated['language'] ?? 'auto');

        try {
            $result = $this->orchestrator->handleMessage(
                conversation: $conversation,
                context: $context,
                rawMessage: $validated['message'],
                pageContext: [
                    'current_path' => $validated['current_path'] ?? '',
                    'page_title' => $validated['page_title'] ?? '',
                    'voice_mode' => (bool) ($validated['voice_mode'] ?? false),
                ],
            );

            return $this->sendResponse($result, 'Message processed successfully.');
        } catch (AIProviderException $e) {
            return $this->sendError($e->toClientSafeMessage(), $e->httpStatus ?: 503);
        }
    }

    public function streamMessage(Request $request, string $uuid): StreamedResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:4000'],
            'current_path' => ['nullable', 'string', 'max:255'],
            'page_title' => ['nullable', 'string', 'max:180'],
            'language' => ['nullable', 'string', 'in:auto,en,bn'],
            'voice_mode' => ['nullable', 'boolean'],
        ]);

        $conversation = $this->findAuthorizedConversation($uuid);
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user(), $validated['language'] ?? 'auto');

        return response()->stream(function () use ($conversation, $context, $validated) {
            $emit = static function (string $event, array $payload): void {
                echo "event: {$event}\n";
                echo 'data: ' . json_encode($payload, JSON_UNESCAPED_UNICODE) . "\n\n";
                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                @flush();
            };

            try {
                $result = $this->orchestrator->handleMessage(
                    conversation: $conversation,
                    context: $context,
                    rawMessage: $validated['message'],
                    pageContext: [
                        'current_path' => $validated['current_path'] ?? '',
                        'page_title' => $validated['page_title'] ?? '',
                        'voice_mode' => (bool) ($validated['voice_mode'] ?? false),
                    ],
                    onDelta: static fn (string $delta) => $emit('delta', ['text' => $delta]),
                    onStatus: static fn (string $phase, ?string $tool) => $emit('status', ['phase' => $phase, 'tool' => $tool]),
                );

                foreach ($result['action_proposals'] ?? [] as $proposal) {
                    $emit('action_proposal', $proposal);
                }

                $emit('done', [
                    'conversation_id' => $conversation->uuid,
                    'message' => $result['assistant_message'],
                ]);
            } catch (AIProviderException $e) {
                $emit('error', [
                    'code' => $e->errorCode,
                    'message' => $e->toClientSafeMessage(),
                ]);
            } catch (\Throwable) {
                $emit('error', [
                    'code' => 'internal_error',
                    'message' => 'StockMate AI encountered an unexpected issue. Please try again.',
                ]);
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    public function feedback(Request $request, AiMessage $aiMessage): JsonResponse
    {
        $validated = $request->validate([
            'feedback' => ['required', 'string', 'in:up,down'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());
        $conversation = $aiMessage->conversation;

        if (! $conversation || $conversation->tenant_id !== $context->tenantId || (int) $conversation->user_id !== (int) $context->user->id) {
            return $this->sendError('Unauthorized message feedback target.', 403);
        }

        $aiMessage->feedback = $validated['feedback'];
        $aiMessage->feedback_note = $validated['note'] ?? null;
        $aiMessage->save();

        return $this->sendResponse($aiMessage->fresh(), 'Feedback recorded.');
    }

    public function getStoreSettings(): JsonResponse
    {
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());
        $configService = app(\App\Services\AI\Config\AIConfigurationService::class);
        $planFeatureService = app(\App\Services\PlanFeatureService::class);

        $defaultLanguage = $configService->string('ai_default_language', 'ai.defaults.language', 'auto');
        if (! in_array($defaultLanguage, ['auto', 'en', 'bn'], true)) {
            $defaultLanguage = 'auto';
        }
        $defaultTone = $configService->string('ai_default_tone', 'ai.defaults.tone', 'professional');
        if (! in_array($defaultTone, ['professional', 'friendly', 'concise'], true)) {
            $defaultTone = 'professional';
        }
        $defaultAutoPlay = $configService->bool('ai_voice_auto_play_default', 'ai.voice.auto_play_default', false);

        $setting = AiStoreSetting::firstOrNew(
            ['tenant_id' => $context->tenantId],
            [
                'store_id' => $context->storeId,
                'preferred_language' => $defaultLanguage,
                'voice_auto_play' => $defaultAutoPlay,
                'tone' => $defaultTone,
            ]
        );

        $resolvedPreferredLanguage = in_array($setting->preferred_language, ['auto', 'en', 'bn'], true)
            ? (string) $setting->preferred_language
            : $defaultLanguage;

        $userAccess = app(\App\Services\AI\Security\AiUserAccessService::class)->resolveEffectiveAccess($context->user);
        $canUseVoice = $context->isSuperAdmin || ($planFeatureService->hasFeature($context->user, 'ai_voice') && $userAccess['voice_enabled']);
        $canUseCustomInstructions = $context->isSuperAdmin || ($planFeatureService->hasFeature($context->user, 'ai_custom_instructions') && $userAccess['custom_instructions_enabled']);

        $payload = array_merge($setting->toArray(), [
            'preferred_language' => $resolvedPreferredLanguage,
            'can_edit_store_settings' => $this->canManageStoreSettings($context),
            'can_manage_user_access' => $userAccess['can_manage_user_access'],
            'can_use_voice' => $canUseVoice,
            'can_use_custom_instructions' => $canUseCustomInstructions,
            'allowed_capabilities' => $userAccess['allowed_capabilities'],
            'allowed_tools' => $userAccess['allowed_tools'],
            'max_custom_instructions_chars' => 2000,
            'defaults' => [
                'preferred_language' => $defaultLanguage,
                'tone' => $defaultTone,
                'voice_auto_play' => $defaultAutoPlay,
            ],
        ]);

        return $this->sendResponse($payload, 'Store AI settings retrieved successfully.');
    }

    public function updateStoreSettings(Request $request): JsonResponse
    {
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());
        if (! $this->canManageStoreSettings($context)) {
            return $this->sendError('You are not authorized to update store AI settings.', 403);
        }

        $validated = $request->validate([
            'custom_instructions' => ['nullable', 'string', 'max:2000'],
            'preferred_language' => ['nullable', 'string', 'in:auto,en,bn'],
            'voice_auto_play' => ['nullable', 'boolean'],
            'tone' => ['nullable', 'string', 'in:professional,friendly,concise'],
        ]);

        $planFeatureService = app(\App\Services\PlanFeatureService::class);
        $userAccess = app(\App\Services\AI\Security\AiUserAccessService::class)->resolveEffectiveAccess($context->user);

        if (! empty(trim((string) ($validated['custom_instructions'] ?? '')))
            && ! $context->isSuperAdmin
            && (! $planFeatureService->hasFeature($context->user, 'ai_custom_instructions') || ! $userAccess['custom_instructions_enabled'])) {
            return $this->sendError('Your current subscription plan or user policy does not include custom AI store instructions (ai_custom_instructions).', 403);
        }

        if (! empty($validated['voice_auto_play'])
            && ! $context->isSuperAdmin
            && (! $planFeatureService->hasFeature($context->user, 'ai_voice') || ! $userAccess['voice_enabled'])) {
            return $this->sendError('Your current subscription plan or user policy does not include Voice AI (ai_voice).', 403);
        }

        $preferredLanguage = in_array($validated['preferred_language'] ?? '', ['auto', 'en', 'bn'], true)
            ? (string) $validated['preferred_language']
            : 'auto';

        $setting = AiStoreSetting::updateOrCreate(
            ['tenant_id' => $context->tenantId],
            [
                'store_id' => $context->storeId,
                'custom_instructions' => isset($validated['custom_instructions'])
                    ? (trim((string) $validated['custom_instructions']) !== '' ? trim((string) $validated['custom_instructions']) : null)
                    : null,
                'preferred_language' => $preferredLanguage,
                'voice_auto_play' => (bool) ($validated['voice_auto_play'] ?? false),
                'tone' => $validated['tone'] ?? 'professional',
                'updated_by' => $context->user->id,
            ]
        );

        return $this->sendResponse($setting, 'Store AI settings saved successfully.');
    }

    private function canManageStoreSettings(AICopilotContext $context): bool
    {
        return app(\App\Services\AI\Security\AiUserAccessService::class)
            ->resolveEffectiveAccess($context->user)['can_edit_store_settings'];
    }

    private function findAuthorizedConversation(string $uuid): AiConversation
    {
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());

        $conversation = AiConversation::where('uuid', $uuid)
            ->where('tenant_id', $context->tenantId)
            ->where('user_id', $context->user->id)
            ->first();

        if (! $conversation) {
            abort(404, 'AI conversation not found.');
        }

        return $conversation;
    }
}
