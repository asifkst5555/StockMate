<?php

namespace App\Http\Requests\AI\Sadmin;

use App\Models\AI\AiProvider;
use App\Services\AI\Security\UrlSafetyValidator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use InvalidArgumentException;

class SaveAiProviderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $providerId = $this->route('aiProvider')?->id ?? $this->route('aiProvider');

        return [
            'slug' => [
                $this->isMethod('POST') ? 'required' : 'sometimes',
                'string',
                'max:64',
                'alpha_dash',
                Rule::unique('ai_providers', 'slug')->ignore($providerId),
            ],
            'name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:120'],
            'driver' => [
                $this->isMethod('POST') ? 'required' : 'sometimes',
                'string',
                Rule::in(AiProvider::DRIVERS),
            ],
            'base_url' => ['nullable', 'string', 'max:500'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'clear_api_key' => ['nullable', 'boolean'],
            'custom_headers' => ['nullable', 'array'],
            'timeout_seconds' => ['nullable', 'integer', 'min:5', 'max:120'],
            'max_retries' => ['nullable', 'integer', 'min:0', 'max:3'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $baseUrl = $this->input('base_url');
            $driver = strtolower((string) ($this->input('driver') ?? $this->route('aiProvider')?->driver ?? ''));

            if ($driver === AiProvider::DRIVER_STUB || ! filled($baseUrl)) {
                return;
            }

            $allowLocal = in_array($driver, [AiProvider::DRIVER_CUSTOM, AiProvider::DRIVER_OPENAI_COMPATIBLE], true)
                && (bool) config('ai.allow_local_providers', false);

            try {
                app(UrlSafetyValidator::class)->validate($baseUrl, $allowLocal);
            } catch (InvalidArgumentException $e) {
                $validator->errors()->add('base_url', $e->getMessage());
            }
        });
    }
}
