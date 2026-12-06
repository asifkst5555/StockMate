<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CreatePrivatePlanOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'plan_id' => 'required|exists:plans,id',
            'name' => 'required|string|max:255',
            'offer_code' => 'required|string|max:50|unique:private_plan_offers,offer_code,' . $this->route('private_offer')?->id,
            'custom_price' => 'nullable|numeric|min:0',
            'discount_percentage' => 'nullable|numeric|between:0,100',
            'custom_duration_days' => 'nullable|integer|min:1',
            'trial_days' => 'nullable|integer|min:0',
            'max_redemptions' => 'nullable|integer|min:1',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ];
    }
}
