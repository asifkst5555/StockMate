<?php

namespace App\Http\Requests;

use App\Models\PaymentMethod;
use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class UpdatePaymentMethodRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $actor = $this->user() ?? Auth::user();
        if (! $actor) {
            return false;
        }
        if ($actor->hasRole(Role::SUPER_ADMIN)) {
            return true;
        }

        $tenantId = getActiveStore()?->tenant_id ?? $actor->tenant_id;
        if (empty($tenantId)) {
            return false;
        }

        $paymentMethodId = $this->route('payment_method');
        if (is_object($paymentMethodId)) {
            $paymentMethodId = $paymentMethodId->id;
        }
        if ($paymentMethodId) {
            $recordTenantId = PaymentMethod::withoutGlobalScope('tenant')->whereKey($paymentMethodId)->value('tenant_id');
            if ($recordTenantId !== null && (string) $recordTenantId !== (string) $tenantId) {
                return false;
            }
        }

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $rules = PaymentMethod::rules();
        $actor = $this->user() ?? Auth::user();
        $tenantId = getActiveStore()?->tenant_id ?? $actor?->tenant_id;
        $paymentMethodId = $this->route('payment_method');
        if (is_object($paymentMethodId)) {
            $paymentMethodId = $paymentMethodId->id;
        }
        if (empty($tenantId) && $paymentMethodId && $actor && $actor->hasRole(Role::SUPER_ADMIN)) {
            $tenantId = PaymentMethod::withoutGlobalScope('tenant')->whereKey($paymentMethodId)->value('tenant_id');
        }

        $uniqueNameRule = Rule::unique('payment_methods', 'name')->ignore($paymentMethodId);
        if (! empty($tenantId)) {
            $uniqueNameRule->where(fn ($q) => $q->where('tenant_id', $tenantId));
        } else {
            $uniqueNameRule->whereRaw('1 = 0');
        }

        $rules['name'] = ['required', 'string', 'max:255', $uniqueNameRule];

        return $rules;
    }
}
