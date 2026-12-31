<?php

namespace App\Models\AI;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiFeatureRoute extends Model
{
    use HasFactory;

    protected $table = 'ai_feature_routes';

    protected $fillable = [
        'feature_key',
        'primary_model_id',
        'fallback_model_ids',
        'temperature',
        'max_tokens',
        'streaming_enabled',
        'is_active',
    ];

    protected $casts = [
        'primary_model_id' => 'integer',
        'fallback_model_ids' => 'array',
        'temperature' => 'float',
        'max_tokens' => 'integer',
        'streaming_enabled' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function primaryModel(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'primary_model_id');
    }
}
