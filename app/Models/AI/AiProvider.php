<?php

namespace App\Models\AI;

use App\Models\SadminSetting;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AiProvider extends Model
{
    use HasFactory;

    public const DRIVER_OPENAI = 'openai';
    public const DRIVER_GEMINI = 'gemini';
    public const DRIVER_ANTHROPIC = 'anthropic';
    public const DRIVER_OPENAI_COMPATIBLE = 'openai_compatible';
    public const DRIVER_CUSTOM = 'custom';
    public const DRIVER_STUB = 'stub';

    public const DRIVERS = [
        self::DRIVER_OPENAI,
        self::DRIVER_GEMINI,
        self::DRIVER_ANTHROPIC,
        self::DRIVER_OPENAI_COMPATIBLE,
        self::DRIVER_CUSTOM,
        self::DRIVER_STUB,
    ];

    protected $table = 'ai_providers';

    protected $fillable = [
        'slug',
        'name',
        'driver',
        'base_url',
        'api_key_encrypted',
        'custom_headers_encrypted',
        'timeout_seconds',
        'max_retries',
        'is_active',
        'is_default',
        'health_status',
        'last_tested_at',
        'last_error',
        'metadata',
    ];

    protected $hidden = [
        'api_key_encrypted',
        'custom_headers_encrypted',
    ];

    protected $casts = [
        'timeout_seconds' => 'integer',
        'max_retries' => 'integer',
        'is_active' => 'boolean',
        'is_default' => 'boolean',
        'last_tested_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function models(): HasMany
    {
        return $this->hasMany(AiModel::class, 'ai_provider_id')->orderBy('sort_order');
    }

    public function hasApiKey(): bool
    {
        return filled($this->getPlainApiKey());
    }

    public function setPlainApiKey(?string $plainKey): void
    {
        $trimmed = $plainKey !== null ? trim($plainKey) : null;
        $this->api_key_encrypted = ($trimmed === null || $trimmed === '')
            ? null
            : SadminSetting::encryptSecret($trimmed);
    }

    public function getPlainApiKey(): ?string
    {
        if (! filled($this->api_key_encrypted)) {
            return null;
        }

        return SadminSetting::decryptSecretIfNeeded($this->api_key_encrypted);
    }

    public function maskedApiKey(): ?string
    {
        $plain = $this->getPlainApiKey();
        if (! filled($plain)) {
            return null;
        }

        $len = strlen($plain);
        if ($len <= 8) {
            return str_repeat('•', $len);
        }

        return substr($plain, 0, 4) . str_repeat('•', 8) . substr($plain, -4);
    }

    public function setCustomHeaders(array $headers): void
    {
        if (empty($headers)) {
            $this->custom_headers_encrypted = null;
            return;
        }

        $this->custom_headers_encrypted = SadminSetting::encryptSecret(json_encode($headers));
    }

    /**
     * @return array<string, string>
     */
    public function getCustomHeaders(): array
    {
        if (! filled($this->custom_headers_encrypted)) {
            return [];
        }

        $json = SadminSetting::decryptSecretIfNeeded($this->custom_headers_encrypted);
        if (! is_string($json) || $json === '') {
            return [];
        }

        $decoded = json_decode($json, true);

        return is_array($decoded) ? $decoded : [];
    }
}
