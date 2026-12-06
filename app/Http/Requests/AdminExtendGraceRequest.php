<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdminExtendGraceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxDays = (int) config('subscription.max_grace_extension_days', 30);

        return [
            'days' => "required|integer|min:1|max:{$maxDays}",
            'reason' => 'required|string|min:3',
        ];
    }
}
