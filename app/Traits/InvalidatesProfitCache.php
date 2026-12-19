<?php

namespace App\Traits;

use App\Services\ProfitCalculationService;
use Illuminate\Support\Facades\Auth;

trait InvalidatesProfitCache
{
    public static function bootInvalidatesProfitCache(): void
    {
        static::saved(function ($model) {
            self::invalidateProfitCacheForModel($model);
        });

        static::deleted(function ($model) {
            self::invalidateProfitCacheForModel($model);
        });
    }

    private static function invalidateProfitCacheForModel($model): void
    {
        $tenantId = $model->tenant_id ?? null;
        foreach (['sale', 'saleReturn', 'purchase', 'purchaseReturn', 'adjustment', 'transfer', 'warehouse'] as $relation) {
            if ($tenantId) {
                break;
            }
            if (method_exists($model, $relation)) {
                $tenantId = $model->{$relation}()->withoutGlobalScope('tenant')->value('tenant_id');
            }
        }
        if (! $tenantId) {
            $tenantId = Auth::user()?->tenant_id;
        }

        ProfitCalculationService::invalidateCacheForTenant($tenantId ? (string) $tenantId : null);
    }
}
