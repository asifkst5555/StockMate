<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\AppBaseController;
use App\Services\AI\DTO\AICopilotContext;
use App\Services\AI\Providers\AIProviderException;
use App\Services\AI\Voice\LiveVoiceSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VoiceLiveController extends AppBaseController
{
    public function __construct(private readonly LiveVoiceSessionService $liveService)
    {
    }

    public function startSession(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'language' => ['nullable', 'string', 'in:auto,en,bn'],
            'voice' => ['nullable', 'string', 'max:64'],
            'conversation_uuid' => ['nullable', 'string', 'max:64'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user(), $validated['language'] ?? 'auto');

        try {
            $session = $this->liveService->startSession($context, $validated);

            return $this->sendResponse($session, 'Live Voice session initialized.');
        } catch (AIProviderException $e) {
            return $this->sendError($e->toClientSafeMessage(), $e->httpStatus ?: 503);
        }
    }

    public function executeToolCall(Request $request, string $sessionId): JsonResponse
    {
        $validated = $request->validate([
            'tool_name' => ['required', 'string', 'max:100'],
            'arguments' => ['nullable', 'array'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());

        try {
            $result = $this->liveService->executeToolCall(
                $sessionId,
                $context,
                $validated['tool_name'],
                $validated['arguments'] ?? [],
            );

            return $this->sendResponse($result, 'Live Voice tool executed.');
        } catch (AIProviderException $e) {
            return $this->sendError($e->toClientSafeMessage(), $e->httpStatus ?: 403);
        }
    }

    public function endSession(Request $request, string $sessionId): JsonResponse
    {
        $validated = $request->validate([
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'end_reason' => ['nullable', 'string', 'max:64'],
            'turns' => ['nullable', 'array', 'max:20'],
            'turns.*.role' => ['required_with:turns', 'string', 'in:user,assistant'],
            'turns.*.content' => ['required_with:turns', 'string', 'max:2000'],
        ]);

        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());

        try {
            $result = $this->liveService->endSession(
                $sessionId,
                $context,
                $validated['duration_seconds'] ?? null,
                $validated['turns'] ?? [],
                $validated['end_reason'] ?? 'user_ended',
            );

            return $this->sendResponse($result, 'Live Voice session ended.');
        } catch (AIProviderException $e) {
            return $this->sendError($e->toClientSafeMessage(), $e->httpStatus ?: 404);
        }
    }
}
