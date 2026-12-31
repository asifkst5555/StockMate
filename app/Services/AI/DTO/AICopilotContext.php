<?php

namespace App\Services\AI\DTO;

use App\Models\Store;
use App\Models\User;
use App\Services\UserAuthorizationService;

class AICopilotContext
{
    /**
     * @param  array<int, int>  $authorizedStoreIds
     * @param  array<int, string>  $authorizedTenantIds
     * @param  array<int, int>  $authorizedWarehouseIds
     */
    public function __construct(
        public readonly User $user,
        public readonly string $tenantId,
        public readonly ?int $storeId,
        public readonly string $storeName,
        public readonly string $currencySymbol,
        public readonly array $authorizedStoreIds,
        public readonly array $authorizedTenantIds,
        public readonly array $authorizedWarehouseIds,
        public readonly bool $isSuperAdmin,
        public readonly string $language = 'auto',
    ) {
    }

    public static function fromAuthenticatedUser(User $user, string $language = 'auto'): self
    {
        $tenantId = (string) ($user->tenant_id ?? '');
        $store = $tenantId !== ''
            ? Store::withoutGlobalScopes()->where('tenant_id', $tenantId)->first()
            : null;

        /** @var UserAuthorizationService $authService */
        $authService = app(UserAuthorizationService::class);
        $storeIds = $authService->authorizedStoreIds($user);
        $tenantIds = $authService->authorizedTenantIds($user);
        $warehouseIds = method_exists($authService, 'authorizedWarehouseIds')
            ? $authService->authorizedWarehouseIds($user)
            : [];

        $currencySymbol = '$';
        if ($store) {
            $attrs = $store->prepareAttributes();
            if (! empty($attrs['currency_symbol'])) {
                $currencySymbol = (string) $attrs['currency_symbol'];
            }
        }

        return new self(
            user: $user,
            tenantId: $tenantId !== '' ? $tenantId : ('user-' . $user->id),
            storeId: $store?->id ? (int) $store->id : null,
            storeName: $store ? ($store->display_name ?: $store->name) : config('app.name', 'StockMate'),
            currencySymbol: $currencySymbol,
            authorizedStoreIds: $storeIds,
            authorizedTenantIds: $tenantIds,
            authorizedWarehouseIds: $warehouseIds,
            isSuperAdmin: $user->hasRole(\App\Models\Role::SUPER_ADMIN),
            language: $language,
        );
    }
}
