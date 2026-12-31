<?php

namespace App\Http\Controllers\Sadmin\AI;

use App\Http\Controllers\AppBaseController;
use App\Http\Requests\AI\Sadmin\SaveAiProviderRequest;
use App\Http\Resources\AI\AiProviderResource;
use App\Models\AI\AiModel;
use App\Models\AI\AiProvider;
use App\Services\AI\Providers\AIProviderManager;
use App\Services\AI\Usage\AIUsageTracker;
use App\Services\AI\Voice\VoiceProviderManager;
use App\Services\Saas\ModuleRegistryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AiProviderController extends AppBaseController
{
    public function __construct(
        private readonly AIProviderManager $providerManager,
        private readonly VoiceProviderManager $voiceProviderManager,
        private readonly AIUsageTracker $usageTracker,
        private readonly ModuleRegistryService $auditService,
    ) {
    }

    public function index(): JsonResponse
    {
        $providers = AiProvider::with('models')->orderBy('id')->get();

        return $this->sendResponse(AiProviderResource::collection($providers), 'AI providers retrieved successfully.');
    }

    public function store(SaveAiProviderRequest $request): JsonResponse
    {
        $data = $request->validated();

        $provider = DB::transaction(function () use ($data, $request) {
            if (! empty($data['is_default'])) {
                AiProvider::query()->update(['is_default' => false]);
            }

            $provider = new AiProvider([
                'slug' => $data['slug'],
                'name' => $data['name'],
                'driver' => $data['driver'],
                'base_url' => $data['base_url'] ?? null,
                'timeout_seconds' => $data['timeout_seconds'] ?? 30,
                'max_retries' => $data['max_retries'] ?? 1,
                'is_active' => (bool) ($data['is_active'] ?? false),
                'is_default' => (bool) ($data['is_default'] ?? false),
                'health_status' => 'untested',
            ]);

            if (! empty($data['api_key'])) {
                $provider->setPlainApiKey($data['api_key']);
            }
            if (! empty($data['custom_headers'])) {
                $provider->setCustomHeaders($data['custom_headers']);
            }
            $provider->save();

            $this->auditService->logAudit(
                $request->user(),
                'ai_provider_created',
                'ai_provider',
                (string) $provider->id,
                null,
                ['slug' => $provider->slug, 'driver' => $provider->driver, 'is_active' => $provider->is_active],
                null,
                $request->ip()
            );

            return $provider->load('models');
        });

        return $this->sendResponse(new AiProviderResource($provider), 'AI provider created successfully.');
    }

    public function update(SaveAiProviderRequest $request, AiProvider $aiProvider): JsonResponse
    {
        $data = $request->validated();
        $previous = ['name' => $aiProvider->name, 'base_url' => $aiProvider->base_url, 'is_active' => $aiProvider->is_active];

        DB::transaction(function () use ($aiProvider, $data, $previous, $request) {
            if (! empty($data['is_default'])) {
                AiProvider::where('id', '!=', $aiProvider->id)->update(['is_default' => false]);
            }

            $aiProvider->fill(collect($data)->only([
                'name',
                'driver',
                'base_url',
                'timeout_seconds',
                'max_retries',
                'is_active',
                'is_default',
            ])->all());

            if (! empty($data['clear_api_key'])) {
                $aiProvider->setPlainApiKey(null);
            } elseif (isset($data['api_key']) && trim((string) $data['api_key']) !== '') {
                $aiProvider->setPlainApiKey($data['api_key']);
            }

            if (array_key_exists('custom_headers', $data)) {
                $aiProvider->setCustomHeaders($data['custom_headers'] ?? []);
            }

            $aiProvider->save();

            $this->auditService->logAudit(
                $request->user(),
                'ai_provider_updated',
                'ai_provider',
                (string) $aiProvider->id,
                $previous,
                ['name' => $aiProvider->name, 'base_url' => $aiProvider->base_url, 'is_active' => $aiProvider->is_active],
                null,
                $request->ip()
            );
        });

        return $this->sendResponse(new AiProviderResource($aiProvider->fresh('models')), 'AI provider updated successfully.');
    }

    public function rotateKey(Request $request, AiProvider $aiProvider): JsonResponse
    {
        $validated = $request->validate([
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear' => ['nullable', 'boolean'],
        ]);

        if (! empty($validated['clear'])) {
            $aiProvider->setPlainApiKey(null);
            $aiProvider->health_status = 'untested';
        } elseif (filled($validated['api_key'] ?? null)) {
            $aiProvider->setPlainApiKey($validated['api_key']);
            $aiProvider->health_status = 'untested';
        } else {
            return $this->sendError('Provide a new API key or set clear=true.', 422);
        }

        $aiProvider->save();

        $this->auditService->logAudit(
            $request->user(),
            ! empty($validated['clear']) ? 'ai_provider_key_cleared' : 'ai_provider_key_rotated',
            'ai_provider',
            (string) $aiProvider->id,
            null,
            ['api_key_configured' => $aiProvider->hasApiKey()],
            null,
            $request->ip()
        );

        return $this->sendResponse(new AiProviderResource($aiProvider->fresh('models')), 'API key updated securely.');
    }

    public function toggle(Request $request, AiProvider $aiProvider): JsonResponse
    {
        $aiProvider->is_active = ! $aiProvider->is_active;
        if (! $aiProvider->is_active) {
            $aiProvider->health_status = 'disabled';
        }
        $aiProvider->save();

        $this->auditService->logAudit(
            $request->user(),
            'ai_provider_toggled',
            'ai_provider',
            (string) $aiProvider->id,
            null,
            ['is_active' => $aiProvider->is_active],
            null,
            $request->ip()
        );

        return $this->sendResponse(new AiProviderResource($aiProvider->fresh('models')), 'AI provider status updated.');
    }

    public function testConnection(Request $request, AiProvider $aiProvider): JsonResponse
    {
        if ($aiProvider->driver !== AiProvider::DRIVER_STUB && ! $aiProvider->hasApiKey()) {
            return $this->sendError('No API key is configured for this provider.', 422);
        }

        $modelId = $request->input('model_id');
        $model = $modelId
            ? $aiProvider->models()->where('id', (int) $modelId)->first()
            : $aiProvider->models()->where('is_active', true)->orderByDesc('is_default')->first();

        if (! $model) {
            $model = new AiModel(['model_key' => (string) $request->input('model_key', 'gpt-4o-mini')]);
        }

        $driver = $this->providerManager->make($aiProvider);
        $result = $driver->testConnection($model);

        $this->usageTracker->markProviderHealth($aiProvider, $result->ok, $result->ok ? null : $result->message);

        return $this->sendResponse([
            'ok' => $result->ok,
            'latency_ms' => $result->latencyMs,
            'http_status' => $result->httpStatus,
            'message' => $result->message,
            'provider' => new AiProviderResource($aiProvider->fresh('models')),
        ], $result->ok ? 'Connection test succeeded.' : 'Connection test failed.');
    }

    public function testVoice(Request $request, AiProvider $aiProvider): JsonResponse
    {
        if ($aiProvider->driver !== AiProvider::DRIVER_STUB && ! $aiProvider->hasApiKey()) {
            return $this->sendError('No API key is configured for this provider.', 422);
        }

        $validated = $request->validate([
            'capability' => ['required', 'string', 'in:stt,tts,live_voice'],
            'model_id' => ['nullable', 'integer', 'exists:ai_models,id'],
        ]);

        $capability = $validated['capability'];
        $model = ! empty($validated['model_id'])
            ? $aiProvider->models()->where('id', (int) $validated['model_id'])->first()
            : $aiProvider->models()->where('is_active', true)->get()->first(
                fn (AiModel $m) => $m->supports($capability)
            );

        $result = $this->voiceProviderManager->testCapability($aiProvider, $model, $capability);

        return $this->sendResponse([
            'ok' => $result->ok,
            'capability' => $capability,
            'model_key' => $model?->model_key,
            'latency_ms' => $result->latencyMs,
            'http_status' => $result->httpStatus,
            'message' => $result->message,
        ], $result->ok ? 'Voice capability verified.' : 'Voice capability test failed.');
    }

    public function destroy(Request $request, AiProvider $aiProvider): JsonResponse
    {
        $slug = $aiProvider->slug;
        $aiProvider->delete();

        $this->auditService->logAudit(
            $request->user(),
            'ai_provider_deleted',
            'ai_provider',
            $slug,
            null,
            null,
            null,
            $request->ip()
        );

        return $this->sendSuccess('AI provider deleted successfully.');
    }
}
