<?php

namespace App\Http\Requests\AI\Sadmin;

use Illuminate\Foundation\Http\FormRequest;

class SaveAiModelRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'ai_provider_id' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'integer', 'exists:ai_providers,id'],
            'model_key' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:120'],
            'display_name' => [$this->isMethod('POST') ? 'required' : 'sometimes', 'string', 'max:150'],
            'capabilities' => ['nullable', 'array'],
            'capabilities.*' => ['string', 'in:chat,streaming,tools,json_mode,vision,stt,tts,live_voice'],
            'context_window' => ['nullable', 'integer', 'min:0', 'max:4000000'],
            'max_output_tokens' => ['nullable', 'integer', 'min:0', 'max:128000'],
            'input_cost_per_1m' => ['nullable', 'numeric', 'min:0'],
            'output_cost_per_1m' => ['nullable', 'numeric', 'min:0'],
            'audio_input_cost_per_min' => ['nullable', 'numeric', 'min:0'],
            'audio_output_cost_per_1k_chars' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
