<?php

namespace App\Rules;

use App\Models\Role;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Validates that a warehouse exists in the active user's tenant scope
 * and is currently enabled for POS operations (`pos_enabled = true`).
 */
class TenantPosEnabledWarehouse implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $user = Auth::user();
        if (! $user) {
            $fail("The selected {$attribute} is invalid.");

            return;
        }

        $query = DB::table('warehouses')->where('id', $value);

        if (! $user->hasRole(Role::SUPER_ADMIN)) {
            $tenantId = getActiveStore()?->tenant_id ?? $user->tenant_id;
            if (empty($tenantId)) {
                $fail("The selected {$attribute} is invalid.");

                return;
            }
            $query->where('tenant_id', $tenantId);
        }

        $warehouse = $query->first(['id', 'pos_enabled']);

        if (! $warehouse) {
            $fail("The selected {$attribute} is invalid.");

            return;
        }

        if (! (bool) ($warehouse->pos_enabled ?? true)) {
            $fail('The selected warehouse is disabled for POS operations.');
        }
    }
}
