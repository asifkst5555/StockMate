<?php

namespace App\Http\Resources\AI;

use App\Models\AI\AiProvider;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin AiProvider */
class AiProviderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'driver' => $this->driver,
            'base_url' => $this->base_url,
            'api_key_configured' => $this->hasApiKey(),
            'api_key_masked' => $this->maskedApiKey(),
            'custom_headers_configured' => ! empty($this->getCustomHeaders()),
            'timeout_seconds' => $this->timeout_seconds,
            'max_retries' => $this->max_retries,
            'is_active' => (bool) $this->is_active,
            'is_default' => (bool) $this->is_default,
            'health_status' => $this->health_status,
            'last_tested_at' => $this->last_tested_at?->toIso8601String(),
            'last_error' => $this->last_error,
            'metadata' => $this->metadata ?? [],
            'models' => $this->whenLoaded('models', fn () => $this->models->map(fn ($m) => [
                'id' => $m->id,
                'model_key' => $m->model_key,
                'display_name' => $m->display_name,
                'capabilities' => $m->capabilities ?? [],
                'context_window' => $m->context_window,
                'max_output_tokens' => $m->max_output_tokens,
                'input_cost_per_1m' => $m->input_cost_per_1m,
                'output_cost_per_1m' => $m->output_cost_per_1m,
                'audio_input_cost_per_min' => $m->audio_input_cost_per_min,
                'audio_output_cost_per_1k_chars' => $m->audio_output_cost_per_1k_chars,
                'is_active' => (bool) $m->is_active,
                'is_default' => (bool) $m->is_default,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
