<?php

namespace App\Http\Controllers\AI;

use App\Http\Controllers\AppBaseController;
use App\Models\AI\AiActionProposal;
use App\Services\AI\Agents\ConfirmationManager;
use App\Services\AI\DTO\AICopilotContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class CopilotActionController extends AppBaseController
{
    public function __construct(private readonly ConfirmationManager $confirmationManager)
    {
    }

    public function index(): JsonResponse
    {
        $context = AICopilotContext::fromAuthenticatedUser(Auth::user());
        $proposals = AiActionProposal::where('tenant_id', $context->tenantId)
            ->where('user_id', $context->user->id)
            ->orderByDesc('id')
            ->limit(25)
            ->get();

        return $this->sendResponse($proposals, 'AI action proposals retrieved.');
    }

    public function confirm(string $uuid): JsonResponse
    {
        $result = $this->confirmationManager->confirm($uuid, Auth::user());

        return $this->sendResponse($result, 'Draft action confirmed and saved safely.');
    }

    public function cancel(string $uuid): JsonResponse
    {
        $proposal = $this->confirmationManager->cancel($uuid, Auth::user());

        return $this->sendResponse($proposal, 'Draft action proposal cancelled.');
    }
}
