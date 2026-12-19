<?php

namespace App\Http\Resources;

use App\Models\Role;

/**
 * Class SupplierResource
 */
class SupplierResource extends BaseJsonResource
{
    public function toArray($request): array
    {
        $user = $request?->user();
        $canViewFullSupplier = $user && (
            $user->hasRole(Role::SUPER_ADMIN)
            || $user->hasAnyPermission(['view_suppliers', 'manage_suppliers', 'create_suppliers', 'edit_suppliers'])
        );

        return $this->projectAttributesPayload(
            parent::toArray($request),
            $canViewFullSupplier,
            fn () => $this->resource->prepareDropdownAttributes()
        );
    }
}
