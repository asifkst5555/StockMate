<?php

namespace App\Http\Resources;

use App\Models\Role;

/**
 * Class CustomerResource
 */
class CustomerResource extends BaseJsonResource
{
    private const FULL_CUSTOMER_PERMISSIONS = [
        'view_customers',
        'manage_customers',
        'create_customers',
        'edit_customers',
        'manage_pos_screen',
        'view_sale',
        'create_sale',
        'edit_sale',
        'manage_sale',
        'manage_quotations',
        'view_sale_return',
        'create_sale_return',
        'edit_sale_return',
        'manage_sale_return',
    ];

    public function toArray($request): array
    {
        $user = $request?->user();
        $canViewFullCustomer = $user && (
            $user->hasRole(Role::SUPER_ADMIN)
            || $user->hasAnyPermission(self::FULL_CUSTOMER_PERMISSIONS)
        );

        return $this->projectAttributesPayload(
            parent::toArray($request),
            $canViewFullCustomer,
            fn () => $this->resource->prepareDropdownAttributes()
        );
    }
}
