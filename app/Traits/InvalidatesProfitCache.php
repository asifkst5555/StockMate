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
        if (! $tenantId && method_exists($model, 'sale')) {
            $tenantId = $model->sale()->withoutGlobalScope('tenant')->value('tenant_id');
        }
        if (! $tenantId && method_exists($model, 'saleReturn')) {
            $tenantId = $model->saleReturn()->withoutGlobalScope('tenant')->value('tenant_id');
        }
        if (! $tenantId && method_exists($model, 'warehouse')) {
            $tenantId = $model->warehouse()->withoutGlobalScope('tenant')->value('tenant_id');
        }
        if (! $tenantId) {
            $tenantId = Auth::user()?->tenant_id;
        }

        ProfitCalculationService::invalidateCacheForTenant($tenantId ? (string) $tenantId : null);
    }
}
