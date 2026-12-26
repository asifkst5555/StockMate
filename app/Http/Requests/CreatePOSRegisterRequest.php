<?php

namespace App\Http\Requests;

use App\Models\POSRegister;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Class CreatePOSRegisterRequest
 */
class CreatePOSRegisterRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return (bool) ($this->user() ?? \Illuminate\Support\Facades\Auth::user());
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return array_merge(POSRegister::$rules, [
            'opening_float' => 'nullable|numeric|min:0',
            'warehouse_id' => ['nullable', 'integer', new \App\Rules\TenantPosEnabledWarehouse()],
            'terminal_id' => 'nullable|integer',
            'currency_id' => 'nullable|integer',
            'notes' => 'nullable|string|max:1000',
            'opening_notes' => 'nullable|string|max:1000',
            'denominations' => 'nullable|array',
        ]);
    }
}
