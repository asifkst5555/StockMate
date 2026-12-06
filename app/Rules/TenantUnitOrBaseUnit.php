<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Validates that a unit ID exists in either `units` or `base_units` for the active tenant.
 */
class TenantUnitOrBaseUnit implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_numeric($value) || (int) $value <= 0) {
            $fail("The {$attribute} field must be a valid unit.");
            return;
        }

        $id = (int) $value;
        $tenantId = Auth::user()?->tenant_id ?: request()->get('tenant_id');

        $existsInUnits = DB::table('units')
            ->where('id', $id)
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId), fn ($q) => $q->whereNull('tenant_id'))
            ->exists();

        if ($existsInUnits) {
            return;
        }

        $existsInBaseUnits = DB::table('base_units')
            ->where('id', $id)
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId), fn ($q) => $q->whereNull('tenant_id'))
            ->exists();

        if (! $existsInBaseUnits) {
            $fail("The selected {$attribute} is invalid.");
        }
    }
}
