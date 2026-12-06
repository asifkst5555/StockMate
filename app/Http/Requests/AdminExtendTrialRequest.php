<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminExtendTrialRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxDays = (int) config('subscription.max_trial_extension_days', 60);

        return [
            'days' => "required|integer|min:1|max:{$maxDays}",
            'reason' => 'required|string|min:3',
        ];
    }
}
