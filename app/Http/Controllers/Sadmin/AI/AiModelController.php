<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\AI\Sadmin\SaveAiModelRequest;
use App\Models\AI\AiModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class AiModelController extends AppBaseController
{
    public function index(): JsonResponse
    {
        $models = AiModel::with('provider:id,slug,name,driver,is_active')
            ->orderBy('ai_provider_id')
            ->orderBy('sort_order')
            ->get();

        return $this->sendResponse($models, 'AI models retrieved successfully.');
    }

    public function store(SaveAiModelRequest $request): JsonResponse
    {
        $data = $request->validated();
        $isActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true;
        if ($isActive && ($msg = $this->deprecatedMessage($data['model_key']))) {
            return $this->sendError($msg, 422);
        }

        $model = DB::transaction(function () use ($data) {
            if (! empty($data['is_default'])) {
                AiModel::where('ai_provider_id', (int) $data['ai_provider_id'])->update(['is_default' => false]);
            }

            return AiModel::create($data)->load('provider:id,slug,name,driver,is_active');
        });

        return $this->sendResponse($model, 'AI model created successfully.');
    }

    public function update(SaveAiModelRequest $request, AiModel $aiModel): JsonResponse
    {
        $data = $request->validated();
        $targetKey = $data['model_key'] ?? $aiModel->model_key;
        $targetActive = array_key_exists('is_active', $data) ? (bool) $data['is_active'] : (bool) $aiModel->is_active;
        if ($targetActive && ($msg = $this->deprecatedMessage($targetKey))) {
            return $this->sendError($msg, 422);
        }

        DB::transaction(function () use ($aiModel, $data) {
            if (! empty($data['is_default'])) {
                AiModel::where('ai_provider_id', $aiModel->ai_provider_id)
                    ->where('id', '!=', $aiModel->id)
                    ->update(['is_default' => false]);
            }

            $aiModel->update($data);
        });

        return $this->sendResponse($aiModel->fresh('provider:id,slug,name,driver,is_active'), 'AI model updated successfully.');
    }

    public function toggle(AiModel $aiModel): JsonResponse
    {
        $nextActive = ! $aiModel->is_active;
        if ($nextActive && ($msg = $this->deprecatedMessage($aiModel->model_key))) {
            return $this->sendError($msg, 422);
        }

        $aiModel->is_active = $nextActive;
        $aiModel->save();

        return $this->sendResponse($aiModel->fresh('provider:id,slug,name,driver,is_active'), 'AI model status updated.');
    }

    private function deprecatedMessage(string $modelKey): ?string
    {
        $deprecated = config('ai.deprecated_models', []);
        if (! isset($deprecated[$modelKey])) {
            return null;
        }

        return sprintf('Model "%s" cannot be activated: %s', $modelKey, (string) $deprecated[$modelKey]);
    }

    public function destroy(AiModel $aiModel): JsonResponse
    {
        $aiModel->delete();

        return $this->sendSuccess('AI model deleted successfully.');
    }
}
