<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiModel extends Model
{
    use HasFactory;

    protected $table = 'ai_models';

    protected $fillable = [
        'ai_provider_id',
        'model_key',
        'display_name',
        'capabilities',
        'context_window',
        'max_output_tokens',
        'input_cost_per_1m',
        'output_cost_per_1m',
        'audio_input_cost_per_min',
        'audio_output_cost_per_1k_chars',
        'is_active',
        'is_default',
        'sort_order',
    ];

    protected $casts = [
        'ai_provider_id' => 'integer',
        'capabilities' => 'array',
        'context_window' => 'integer',
        'max_output_tokens' => 'integer',
        'input_cost_per_1m' => 'float',
        'output_cost_per_1m' => 'float',
        'audio_input_cost_per_min' => 'float',
        'audio_output_cost_per_1k_chars' => 'float',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    public function supports(string $capability): bool
    {
        return in_array($capability, $this->capabilities ?? [], true);
    }

    public function estimateCost(int $tokensIn, int $tokensOut, float $audioSeconds = 0.0, int $ttsChars = 0): float
    {
        $textCost = (($tokensIn / 1_000_000) * (float) $this->input_cost_per_1m)
            + (($tokensOut / 1_000_000) * (float) $this->output_cost_per_1m);
        $sttCost = ($audioSeconds / 60.0) * (float) $this->audio_input_cost_per_min;
        $ttsCost = ($ttsChars / 1000.0) * (float) $this->audio_output_cost_per_1k_chars;

        return round($textCost + $sttCost + $ttsCost, 6);
    }
}
